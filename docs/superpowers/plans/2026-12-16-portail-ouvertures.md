# Portail Ouvertures — plan de construction

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** un 7e portail « Ouvertures » qui réunit la pré-ouverture (suivi, candidats, formations pré-ouverture et
ouverture, guide, compétences, examens) sous un seul menu, et le retire du portail Formation.

**Architecture:** deux moteurs existants sous une adresse : `/ouvertures/` (la page `sf.js` du Suivi franchisé) et
`/ouvertures/formation/` (l'application de Formation, mêmes fichiers servis par un second alias, en mode « ouvertures »).
Le menu est défini UNE fois (`formation/public/formation/ouvertures.js`) et lu par les deux. La matrice gagne `ouvertures`.

**Tech Stack:** PHP 8 sans framework, JavaScript sans compilation, Apache (alias de `shared/bin/deploy.sh`), tests PHP et Node.

**Spec:** `docs/superpowers/specs/2026-12-16-portail-ouvertures-design.md`

## Global Constraints

- Aucune donnée ne bouge : aucune table, aucune route d'API renommée.
- `/suivi-franchise/app/`, `/suivi-franchise/formation/`, `/suivi-franchise/api/…` ne changent pas (téléphones, QR, relais du CRM).
- `shared/src/erp_connexion.php` et `recrutement/app/crm/api/lib/erp_connexion.php` restent IDENTIQUES.
- `garde.js` (shared et formation), `portails.js` / `portails.css` (shared et formation) restent des copies IDENTIQUES.
- Sigle du portail : `O` ; nom : « Ouvertures » ; clé : `ouvertures` ; adresse : `/ouvertures/` ; kicker du rail : « Portail des ouvertures ».
- Français partout (code commenté, interface, commits) ; écrans sobres, ni badge ni pastille.

## Review Focus

- Un lien `?de=` du CRM vers `/suivi-franchise/#dossier?id=3` : arrive sur `/ouvertures/#dossier?id=3`, `?de=` gardé (Task 4).
- Un ancien favori `/formation/#/rfcompetences/C-012` : s'ouvre sous `/ouvertures/formation/#/rfcompetences/C-012` ; `/formation/#/rfcompetences/produit` reste dans Formation (Task 3).
- Un compte avec Formation seul qui ouvre `/ouvertures/` : renvoyé au choix du portail, et l'API du suivi lui répond 403 (Tasks 1, 2).
- Un compte avec Ouvertures seul : les écrans pré-ouverture de Formation (qui lisent `/formation/ref`, `/formation/examens…`) marchent (Task 1).
- `/consulant_bo/ouvertures/…` (site assemblé du cockpit) : revient à `/ouvertures/…` (Task 5).

---

### Task 1: La matrice à sept portails et les droits de l'API

**Files:**
- Modify: `shared/src/erp_connexion.php`, `recrutement/app/crm/api/lib/erp_connexion.php` (ligne `ERPC_PORTAILS`)
- Modify: `shared/src/connexion.php` (`CONNEXION_NOMS`, `connexionPortailDe`, semis, `connexionPdo`)
- Modify: `shared/src/acces.php` (`accesPortailsDe`, la garde de portail vers la ligne 480)
- Modify: `shared/src/erp_cles.php` (`ERP_ALIAS_PORTAILS` + `'ouvertures'`)
- Test: `shared/bin/tests_connexion_routes.php`, `shared/bin/tests_connexion.php`, `shared/bin/tests_portails.php`

**Interfaces:**
- Produces: `ERPC_PORTAILS = ['marketing', 'recrutement', 'formation', 'ouvertures', 'pilotage', 'agents', 'commercial']` ;
  `connexionPortailDe('/formation/suivi-franchise/…') === 'ouvertures'` ; `function connexionOuverturesSemer(PDO $pdo): int`
  (comptes complétés) ; entrée `['cle' => 'ouvertures', 'nom' => 'Ouvertures', 'role' => 'Suivi des ouvertures, formation du franchisé', 'url' => '/ouvertures/']`.

- [ ] **Step 1: Tests qui échouent** (dans `tests_connexion_routes.php`) :
  - `verifier('sept portails', array_column(accesPortailsDe('/c/', '', ''), 'cle'), ERPC_PORTAILS)` et `count(ERPC_PORTAILS) === 7` ;
  - `connexionPortailDe('/formation/suivi-franchise/dossiers') === 'ouvertures'`, `connexionPortailDe('/formation/ref') === 'formation'` ;
  - session d'un compte `portails = 'ouvertures'` : `accesRefus('GET', '/formation/ref')` → `null` ; `accesRefus('GET', '/formation/suivi-franchise/dossiers')` → `null` ;
  - session d'un compte `portails = 'formation'` : `accesRefus('GET', '/formation/suivi-franchise/dossiers')[0] === 403` ;
  - semis : un compte `formation` reçoit `ouvertures` (`connexionOuverturesSemer` rend 1) ; second appel rend 0 ; un compte
    dont on retire ensuite `ouvertures` ne le reçoit plus (réglage `ouvertures_seme` = '1' dans `erp_connexion_reglages`).
- [ ] **Step 2:** `php shared/bin/tests_connexion_routes.php` → ÉCHECS.
- [ ] **Step 3:** implémenter. `connexionOuverturesSemer` : si `erpc_reglage($pdo, 'ouvertures_seme') !== '1'`, ajoute
  `ouvertures` à chaque compte qui a `formation`, écrit le réglage (par « Système »), journalise « Portail Ouvertures : ouvert
  aux comptes de Formation (n) » ; appelé une fois par requête depuis `connexionPdo()`. La garde de portail d'`acces.php` :
  permis si `$p` est dans les portails du compte, ou si `$p === 'formation'` et le compte a `ouvertures`.
  Mettre à jour la ligne de `CONNEXION_NOMS` et la copie du CRM (même ligne).
- [ ] **Step 4:** `php shared/bin/tests_connexion_routes.php`, `php shared/bin/tests_connexion.php`, `php shared/bin/tests_portails.php`,
  `php shared/bin/tests_noms_globaux.php`, `bash recrutement/tools/check-traduction.sh` (si présent) → OK.
- [ ] **Step 5: Commit** « Connexion commune : le portail Ouvertures dans la matrice et les droits de l'API ».

### Task 2: Le menu d'Ouvertures, une seule définition, et les sélecteurs

**Files:**
- Create: `formation/public/formation/ouvertures.js` (UMD : `window.FormationOuvertures`, `module.exports`)
- Create: `formation/bin/tests_portail_ouvertures.cjs`
- Modify: `shared/public/assets/js/portails.js` + copie `formation/public/formation/portails.js` (`SIGLES.ouvertures = 'O'`)
- Modify: `shared/public/connexion/connexion.js` (`SIGLES.ouvertures = 'O'`)
- Modify: `shared/public/assets/js/garde.js` + copie `formation/public/formation/garde.js` (attribut `data-portail-chemin`)

**Interfaces:**
- Produces (`ouvertures.js`) :
  - `MENU` : `[{titre, entrees: [{libelle, sf: '<vue sf.js>'} | {libelle, fo: '<écran>', sous?: '<sous-adresse>', allume?: [écrans]}]}]`,
    dans l'ordre : **Ouvertures** (sf `dossiers`, `taches`, `agenda`) ; **Formation du franchisé** (sf `formation` « Candidats en
    formation » ; fo `rfformations` « Formations » ; fo `rfformations` sous `pre/demarches` « Guide et démarches », allume `rfpre` ;
    fo `rfcompetences` « Compétences » ; fo `rfform` « Guide formations et compétences » ; sf `examens` « Examens théoriques » ;
    fo `rfexamens` « Banque de questions » ; sf `formateurs` ; sf `renouvellements`) ; **Après l'ouverture** (sf `equipes`) ;
    pied sans titre (sf `reglages` « Réglages de l'application »).
  - `portailDeRoute(ecran: string, a: string[], courant: 'formation'|'ouvertures'): 'formation'|'ouvertures'` : `ouvertures` pour
    `rfexamens`, `rfpre`, `rfform`, `rfcompetences` sauf `a[0] === 'produit'`, `rfformations` avec `a[0]` ∈ {`pre`, `ouv`} ;
    `rfformations` sans phase → `courant` ; tout le reste → `formation`.
  - `phasesDe(portail)` : `ouvertures` → `['pre', 'ouv']`, `formation` → `['con']`.
  - `estOuvertures(pathname: string): boolean` : vrai si le chemin contient `/ouvertures/`.
- garde : `data-portail-chemin="/ouvertures/=ouvertures"` : si `location.pathname` contient le préfixe, le portail exigé est celui-là.

- [ ] **Step 1: Test qui échoue** `tests_portail_ouvertures.cjs` (node, `assert`) :
  - `portailDeRoute('rfcompetences', ['C-012'], 'formation') === 'ouvertures'` ; `(…, ['produit'], 'ouvertures') === 'formation'` ;
  - `portailDeRoute('rfformations', ['con'], 'ouvertures') === 'formation'` ; `(…, ['ouv'], 'formation') === 'ouvertures'` ; `(…, [], 'formation') === 'formation'` ;
  - `portailDeRoute('sopcomp', [], 'ouvertures') === 'formation'` ; `portailDeRoute('accueil', [], 'ouvertures') === 'formation'` ;
  - chaque `sf` du MENU est une vue de `ECRANS` de `sf.js` (lire le fichier, regex `^\s{4}(\w+): \[`), chaque vue de `ECRANS` sauf `dossier` et `application` est dans le MENU ;
  - `phasesDe('ouvertures')` deep-equal `['pre', 'ouv']`.
- [ ] **Step 2:** `node formation/bin/tests_portail_ouvertures.cjs` → échec (fichier absent).
- [ ] **Step 3:** écrire `ouvertures.js`, les sigles, l'attribut de la garde.
- [ ] **Step 4:** le test node passe ; `php shared/bin/tests_portails.php` (copies identiques) passe.
- [ ] **Step 5: Commit** « Ouvertures : le menu défini une fois, le sigle O, la garde par chemin ».

### Task 3: L'application de Formation en deux modes

**Files:**
- Modify: `formation/public/formation/index.html` (charger `ouvertures.js` avant `portail.js` ; garde `data-portail-chemin="/ouvertures/=ouvertures"`)
- Modify: `formation/public/formation/portail.js` (`window.FormationPortail` : rail et défaut selon le mode ; phases filtrées ; onglet « Compétences produit » caché en mode ouvertures ; textes de l'accueil)
- Modify: `formation/public/formation/formation.js` (kicker, `Portails.html(mode)`, renvoi d'une route d'un autre portail)

**Interfaces:**
- Consumes: `FormationOuvertures.MENU`, `portailDeRoute`, `phasesDe`, `estOuvertures` (Task 2).
- Mode = `estOuvertures(location.pathname) ? 'ouvertures' : 'formation'`.

- [ ] **Step 1:** rail du mode formation : Formation (Accueil ; « Formation continue » = `rfcontinue`, allume `rfformations` ;
  Postes ; Données du panel), Opérationnel (les cinq d'aujourd'hui, puis « Compétences ↔ SOP » = `sopcomp`, « Compétences produit »
  = `rfcompetences` sous `produit`), Médiathèque, Documents — inchangés. « Formations », « Examens théoriques », « Compétences » sortent.
- [ ] **Step 2:** rail du mode ouvertures construit depuis `MENU` : `fo` → `[fo, libelle, allume || [], sous]`, `sf` → `['ext:../#' + sf, libelle, []]` ;
  défaut `rfformations` ; kicker « Portail des ouvertures » ; sélecteur `Portails.html('ouvertures')`.
- [ ] **Step 3:** à chaque route : si `portailDeRoute(ecran, a, mode) !== mode`, `location.replace` vers l'autre adresse
  (`/formation/` ↔ `/ouvertures/formation/`, préfixe pris dans `location.pathname`), même `#/…`.
- [ ] **Step 4:** `ecranFormations` : `PH` filtré par `phasesDe(mode)`, phase par défaut = la première ; accueil : « Quand ? » →
  « En formation continue (recyclages) ; avant l'ouverture et pendant les 6 semaines de lancement : portail Ouvertures. »,
  « Où ? » → « Ce portail, menu Formation : Formation continue, Postes ; le portail Ouvertures pour la formation du franchisé. »
- [ ] **Step 5: Vérifier** (serveur local, Task 5 pour les alias, ou `shared/public/router.php`) : `node formation/bin/tests_portail_ouvertures.cjs`,
  `php formation/bin/tests_formation.php`, puis Playwright : `/formation/#/rfcompetences/C-001` → URL finale `/ouvertures/formation/#/rfcompetences/C-001` ;
  `/ouvertures/formation/#/rfmetiers` → `/formation/#/rfmetiers` ; le rail de `/formation/` ne contient ni « Examens théoriques » ni « Compétences ».
- [ ] **Step 6: Commit** « Formation : deux modes, Formation (manuel) et Ouvertures (pré-ouverture) ».

### Task 4: La page Ouvertures, les renvois et la signature

**Files:**
- Create: `formation/public/ouvertures/index.html` (modèle : `formation-candidats/index.html` ; garde `assets/js/garde.js` `data-siege="1" data-portail="ouvertures"` ; `assets/js/portails.js` et `assets/css/portails.css` ; `formation/ouvertures.js` ; `SF_PAGE.cle = 'ouvertures'`, `kicker/titre « Ouvertures »`, `groupes` construits depuis `MENU`, `liens` : CRM seulement ; noyau et écrans `../suivi-franchise/…`)
- Modify: `formation/public/suivi-franchise/sf.js` (une entrée de groupe peut être `{libelle, href, ico}` → `lienRail` ; `ECRANS[v][3]` des deux pages → `'ouvertures'` ; `teteRail` : `Portails.html(PAGE.portail)` si chargé)
- Modify: `formation/public/suivi-franchise/index.html`, `formation/public/formation-candidats/index.html` → renvois : `location.replace('/ouvertures/' + location.search + location.hash)` (préfixe d'hôte gardé)
- Modify: `formation/src/suivi_franchise/qui.php` (`sf_qui_verifie` : `\connexionIdentite()` EN PREMIER → `['nom' => $c['nom'], 'fonction' => 'Ouvertures']`)
- Test: `formation/bin/tests_suivi_franchise.php` (ou un test PHP voisin) pour la signature

- [ ] **Step 1: Test qui échoue** : avec une session `erp_s` valide ET un cookie `sf_qui` signé « Pierre · Recrutement & développement »,
  `sf_qui_verifie()` rend `['nom' => '<nom du compte>', 'fonction' => 'Ouvertures']` ; sans session, il rend le cookie comme avant.
- [ ] **Step 2:** le lancer → échec.
- [ ] **Step 3:** implémenter (qui.php, sf.js, les trois pages).
- [ ] **Step 4: Vérifier** : le test passe ; `php formation/bin/sf_port_verifier.php` ; Playwright : `/suivi-franchise/?de=x#dossier?id=3` →
  `/ouvertures/?de=x#dossier?id=3` ; `/formation-candidats/#formateurs` → `/ouvertures/#formateurs` ; le rail de `/ouvertures/` et celui de
  `/ouvertures/formation/` listent les mêmes libellés dans le même ordre ; « Compétences » mène à `/ouvertures/formation/#/rfcompetences`.
- [ ] **Step 5: Commit** « Ouvertures : la page du portail, les anciennes adresses y mènent, la signature de la connexion commune ».

### Task 5: Servir le portail, documenter, livrer

**Files:**
- Modify: `shared/bin/deploy.sh` (après le bloc `/formation-candidats/`) :
  `RedirectMatch 301 ^/ouvertures$ /ouvertures/` ; `RedirectMatch 301 ^${ALIAS_PATH}/ouvertures(/.*)?$ /ouvertures$1` ;
  `AliasMatch ^/ouvertures/formation/api/cockpit(/.*)?$ …/api/index.php` ; `AliasMatch ^/ouvertures/api/cockpit(/.*)?$ …/api/index.php` ;
  `Alias /ouvertures/assets/ …/public/assets/` ; `Alias /ouvertures/formation/ …/public/formation/` ; `Alias /ouvertures/ …/public/ouvertures/` (dans cet ordre) ;
  une ligne de recette comme celle de Formation (`/ouvertures/` → 200).
- Modify: `shared/public/router.php` (les mêmes adresses en développement)
- Modify: `docs/PORTAILS.md`, `formation/CLAUDE.md`, `shared/deploy.trigger`

- [ ] **Step 1:** `php shared/bin/assembler_public.php /tmp/…/public --essai` liste `ouvertures` ; `bash -n shared/bin/deploy.sh`.
- [ ] **Step 2:** tous les tests : `tests_noms_globaux`, `test_chargement`, `tests_connexion*`, `tests_portails`, `tests_adresse_cockpit`,
  `trooper/tests/acces.php`, `formation/bin/tests_*.php` (ceux qui tournent sans base), le test node ; parcours Playwright des Review Focus.
- [ ] **Step 3:** captures « après » réelles dans `docs/maquettes/portail-ouvertures/` ; commit « Ouvertures : alias, registre, mise en ligne ».
- [ ] **Step 4:** PR vers `claude/new-session-deedox`, fusion, avance rapide de la branche de déploiement, suivi de la livraison
  (et de `recrutement-deploy.yml`, déclenchée par la copie d'`erp_connexion.php`).
