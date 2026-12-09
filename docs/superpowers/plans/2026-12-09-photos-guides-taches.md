# Photos guides des tâches — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** pour chaque tâche contrôlée en photo, des photos guides avec des textes en nombre illimité, montrées au
consultant et envoyées à l'IA qui propose la note.

**Architecture:** un module serveur `consultant/src/ia_guides.php` (table `con_cq_guide`, quatre routes), branché dans
`ep_pwa_task_detail` (le volet) et `ep_ia_note` (l'IA) ; à l'écran, un bloc dans la carte de l'assistant
d'entraînement (`tplIaAnalyse` / `valsIaAnalyse`) et une rangée dans le volet de notation.

**Tech Stack:** PHP 8.3, MySQL 8 (SQLite en mémoire pour les tests), JS sans framework du cockpit
(`shared/public/assets/js/app.js`, `templates.js`, `assets/css/app.css`).

**Spec:** `docs/superpowers/specs/2026-12-09-photos-guides-taches-design.md`

## Global Constraints

- Tables du domaine : préfixe `con_` ; la table se crée par `ensureIaGuides()` (CREATE TABLE IF NOT EXISTS), comme
  `con_cq_exemple`.
- Un guide : `sujet` VARCHAR(200) (clé du rayon ou `tache:<nom>`), `photo` chemin sous `public/` ou NULL, `textes`
  JSON (liste de chaînes), `ordre`, `par`, `le`.
- Photos sous `uploads/rayons/guides/` par `psImage` (JPEG, PNG, WebP, 6 Mo) ; au navigateur, `rvReduire`.
- Un texte : 1 000 caractères au plus (`IA_GUIDE_TEXTE_MAX`), vide écarté ; nombre de guides et de textes illimité.
- L'IA reçoit tous les textes, et les 6 premières photos de guide (`IA_GUIDES_ENVOYES = 6`).
- Les magasins ne voient rien ; l'analyse (`POST /ia/analyser`) ne change pas.
- Écran sobre : pas de badge, rectangles aux coins arrondis, pas de bande de couleur sur un bord (DESIGN_SYSTEM §2).
- Journal : `journalAdd('CEO', 'Assistant de notation', 'Guide « <nom du sujet> »', …)`.

## Review Focus

- Un sujet de tâche dont le nom contient des guillemets, des accents ou une apostrophe typographique : le guide se
  retrouve tel quel (clé identique entre l'écran, `iaTypeTache` et la base).
- Une photo de comptoir « après-midi » : elle reçoit les guides de son rayon (même clé que la photo du matin).
- Un guide sans photo (créé par « Reprendre comme texte de la tâche ») : il n'envoie aucune image à l'IA et ne casse
  pas le volet.
- Un fichier de guide effacé du disque : l'IA l'ignore sans erreur (comme les références locales d'aujourd'hui).
- Un texte vidé puis quitté : il est retiré, et un guide sans photo qui n'a plus de texte est supprimé.

---

### Task 1: Le module serveur des guides

**Files:**
- Create: `consultant/src/ia_guides.php`
- Modify: `shared/public/api/index.php` (require du module à côté de celui de `ia_assistant.php` ; routes GET près
  de la ligne 983, écritures près de la ligne 1328)
- Test: `consultant/bin/tests_ia_guides.php` (même banc que `tests_ia_assistant.php` : `Db` SQLite avec le `fx` de
  `tests_autocontrole.php`, doublures `setting`, `body`, `journalAdd`, `psImage`, `psAuteur`)

**Interfaces:**
- Produces:
  - `ensureIaGuides(): void`
  - `iaGuidesPour(string $sujet): array` — `[['id' => int, 'sujet' => string, 'photo' => ?string, 'textes' => string[], 'ordre' => int], …]`, par `ordre` puis `id`
  - `iaGuideTextes(mixed $textes): ?array` — nettoie (trim, vides écartés) ; null si un texte dépasse 1 000
  - `ep_ia_guides(): array` — `GET /ia/guides` → `['guides' => (object) [sujet => [guide…]], 'envoyes' => 6, 'texteMax' => 1000]`
  - `wr_ia_guide_creer(): array` — `POST /ia/guides` `{sujet, data?, textes?}` → `ep_ia_guides() + ['ok' => true, 'id' => int]`
  - `wr_ia_guide_modifier(int $id): array` — `PUT /ia/guides/{id}` `{textes?, data?}` → `ep_ia_guides() + ['ok' => true]`
  - `wr_ia_guide_retirer(int $id): array` — `DELETE /ia/guides/{id}` → `ep_ia_guides() + ['ok' => true]`
  - constantes `IA_GUIDES_ENVOYES = 6`, `IA_GUIDE_TEXTE_MAX = 1000`

- [ ] **Step 1: Write the failing tests** in `consultant/bin/tests_ia_guides.php`, sections and assertions :
  - « Créer » : `POST {sujet:'tache:Photo des bons de commande', data:'data:image/jpeg;base64,…', textes:['A','  ','B']}`
    → `ok`, `iaGuidesPour(…)[0]['textes'] === ['A','B']`, photo `uploads/rayons/guides/….jpg` (psImage appelé avec un
    chemin qui commence par `uploads/rayons/guides/`) ; sans `data` ni texte → 422 ; sujet vide ou sans `tache:` et
    inconnu de `rvListe()` → 400 ; un texte de 1 001 caractères → 422, rien d'écrit ; sujet `viennoiseries` accepté.
  - « Ordre » : trois guides créés → `ordre` 1, 2, 3 et rendus dans cet ordre.
  - « Modifier » : `PUT textes ['C']` remplace la liste ; `PUT data` remplace la photo (l'ancien chemin est dans la
    liste des fichiers effacés) ; id inconnu → 404 ; `PUT textes []` sur un guide sans photo → le guide est supprimé.
  - « Retirer » : `DELETE` → absent de `iaGuidesPour` ; id inconnu → 404 ; une entrée de journal par écriture.
  - « Clé » : sujet `tache:Photo d’« accueil » été` créé puis relu par la même chaîne → trouvé.

- [ ] **Step 2: Run** `php consultant/bin/tests_ia_guides.php` — Expected : échec (`ia_guides.php` introuvable).

- [ ] **Step 3: Implement `consultant/src/ia_guides.php`** : table `con_cq_guide` (`id INT AUTO_INCREMENT PRIMARY KEY`,
  `sujet VARCHAR(200) NOT NULL`, `photo VARCHAR(255) NULL`, `textes MEDIUMTEXT NOT NULL`, `ordre INT NOT NULL`,
  `par VARCHAR(120) NULL`, `le DATETIME NOT NULL`, `KEY sujet (sujet)`) ; le sujet se valide par `iaSujet()` de
  `ia_assistant.php` ; photo nommée `uploads/rayons/guides/<rvCle(sujet)>-<date YmdHis>-<4 hex>` ; effacement des
  fichiers par `@unlink` sur `__DIR__ . '/../../public/' . $photo` (en test, une doublure globale
  `$GLOBALS['IA_GUIDE_EFFACER']` callable si posée, comme `IA_TELECHARGER`) ; id par `Db::pdo()->lastInsertId()`.
  Puis les quatre routes dans `index.php` (`DELETE` par `preg_match('#^/ia/guides/(\d+)$#')`, comme formation).

- [ ] **Step 4: Run** `php consultant/bin/tests_ia_guides.php` — Expected : tous « ok », code de sortie 0 ;
  `php shared/bin/tests_noms_globaux.php` et `php shared/bin/test_chargement.php` passent.

- [ ] **Step 5: Commit** `git add consultant/src/ia_guides.php consultant/bin/tests_ia_guides.php shared/public/api/index.php && git commit -m "Guides des tâches : table, routes et tests"`

### Task 2: Les guides dans le volet et pour l'IA

**Files:**
- Modify: `shared/src/endpoints.php` (`ep_pwa_task_detail`, après le bloc des exemples ~l. 4870 ; `ep_ia_note` ~l. 8140-8170)
- Modify: `shared/src/anthropic.php` (`noterPhoto`, l. 107-127)
- Modify: `consultant/src/ia_assistant.php` (`ep_ia_analyses`, liste des sujets)
- Test: `consultant/bin/tests_ia_guides.php` (sections ajoutées)

**Interfaces:**
- Consumes: `iaGuidesPour(string): array`, `IA_GUIDES_ENVOYES` (Task 1) ; `iaTypeTache(string): array` (existant).
- Produces:
  - `iaGuidesRegles(string $sujet): array` (dans `ia_guides.php`) → `['textes' => string, 'refs' => [['chemin' => abs, 'lib' => string], …]]` :
    `textes` = `"Ce que la photo doit montrer (consultant) :\n- …"` (tous les textes de tous les guides, '' s'il n'y en a pas) ;
    `refs` = les 6 premiers guides avec photo, `lib` = `'Photo GUIDE n du consultant — elle montre : t1 ; t2'`.
  - `ep_pwa_task_detail()` rend `'guides' => [['photo' => ?string, 'textes' => string[]], …]` (clé du sujet :
    `iaTypeTache($out['tache'])['cle']`), `[]` sans tâche.
  - `noterPhoto` accepte `$regles['guides']` (même forme que `refs`), ajoutés après les autres références, même quand
    la fiche technique est présente ; plafond total `3 + IA_GUIDES_ENVOYES`.
  - `ep_ia_analyses()` : `sujets` contient aussi chaque tâche de `iaTachesConnues()` avec `photo` vrai, qui n'est pas
    une photo de comptoir (`rvRayonDeTache` null) et pas encore listée, avec `n = 0`.

- [ ] **Step 1: Write the failing tests** :
  - `iaGuidesRegles('tache:X')` sans guide → `['textes' => '', 'refs' => []]` ; avec 8 guides photo → 6 refs ; textes
    réunis dans l'ordre ; un guide sans photo → ses textes dans `textes`, aucune ref.
  - `iaTypeTache('Photo du comptoir après-midi - Pâtisseries')['cle'] === iaTypeTache('Photo du comptoir - Pâtisseries')['cle']`.
  - `ep_ia_analyses()` (avec `setting('iaTachesConnues')` doublé : `{le: time(), v: {12: {nom:'Photo des bons', photo:true}, 13: {nom:'Nettoyage', photo:false}, 14: {nom:'Photo du comptoir - Tartes', photo:true}}}`)
    → contient `tache:Photo des bons` avec `n = 0`, pas `tache:Nettoyage`, pas `tache:Photo du comptoir - Tartes`.

- [ ] **Step 2: Run** `php consultant/bin/tests_ia_guides.php` — Expected : échec sur `iaGuidesRegles` non défini.

- [ ] **Step 3: Implement** `iaGuidesRegles`, la liste des sujets, `guides` dans `ep_pwa_task_detail`, et dans
  `ep_ia_note` : `$g = iaGuidesRegles(iaTypeTache((string) $d['tache'])['cle'])` ; `$regles['criteres']` reçoit
  `"\n" . $g['textes']` quand non vide ; `$regles['guides'] = $g['refs']` ; `$out['references']` les compte. Dans
  `noterPhoto`, une boucle sur `$regles['guides']` après le bloc actuel, même filtre (`is_file`, 5 Mo) ; `$tache`
  reste annoncé après les références.

- [ ] **Step 4: Run** `php consultant/bin/tests_ia_guides.php`, `php consultant/bin/tests_ia_assistant.php`,
  `php consultant/bin/tests_ia_controles_auto.php`, les deux tests bloquants — Expected : tous verts.

- [ ] **Step 5: Commit** `git commit -m "Guides des tâches : envoyés à l'IA et rendus au volet"` (fichiers de la tâche).

### Task 3: L'écran — bloc de l'assistant et volet de notation

**Files:**
- Modify: `shared/public/assets/js/app.js` (`valsIaAnalyse` ~l. 14790, méthodes nouvelles à côté de `iaCg*` ; `common.ctrlDet` ~l. 13553)
- Modify: `shared/public/assets/js/templates.js` (`tplIaAnalyse` ~l. 2597 ; volet ~l. 5919)
- Modify: `shared/public/assets/css/app.css` (après `.ia-ana`, préfixe `ia-gd`, repris de la maquette)
- Modify: `consultant/docs/maquettes/photos-guides-taches/` : `LISEZMOI.md` (choix, validation du 09/12/2026) et
  `ecran-reel.png` (capture du cockpit local après coup)
- Modify: `consultant/CLAUDE.md` (une puce « Photos guides des tâches »)

**Interfaces:**
- Consumes: les routes de Task 1, `guides` du détail (Task 2), `rvReduire(f): Promise<dataURL>` (existant).
- Produces (app.js) : `iaGdLire(forcer)` (lit `GET /ia/guides` dans `this._iaGd`), `iaGdCreer(sujet, {data?, textes?})`,
  `iaGdTextes(id, textes)`, `iaGdPhoto(id, fichier)`, `iaGdRetirer(id)` ; `valsIaAnalyse` rend `gd = { guides: [{ photo, textes: [{ texte, set, retirer }], ajouterTexte, retirer, fichier }], nouveau (onchange du fichier), busy }`
  et `an.reprendreTache` (crée un guide sans photo avec la consigne proposée) pour un sujet `tache:`.

- [ ] **Step 1: Implement** le bloc tel que `maquette.html` (vue « après ») : sous `.ctl`, « Ce que la photo doit
  montrer », une colonne par guide (vignette ou case « sans photo — ajouter une photo », ✕ ; ses textes en
  `textarea` enregistrés au `change`, ✕ ; « + » ajoute un champ vide qui n'existe qu'à l'écran tant qu'il est vide),
  la case « + » en pointillé (`<label>` avec `<input type=file hidden>`), pied « chaque texte s’enregistre en quittant
  le champ ». Retirer un guide demande confirmation (`window.confirm`), comme un point de la consigne générale. Dans
  la carte « Consigne proposée », pour un sujet `tache:`, le bouton « Reprendre comme texte de la tâche » remplace la
  phrase « à reprendre dans sa checklist ». Notifications : « Guide ajouté — l’IA le reçoit avec chaque photo de cette
  tâche », « Texte enregistré », « Guide retiré ».

- [ ] **Step 2: Implement** le volet : sous les photos d'exemple (et pour toute tâche, pas seulement un rayon), une
  rangée « Ce que la photo doit montrer » : vignettes cliquables (nouvel onglet) et leurs textes en liste, rien si
  `guides` est vide.

- [ ] **Step 3: Verify** au navigateur : serveur PHP local (`php -S 127.0.0.1:8098 -t <site assemblé>` après
  `php shared/bin/assembler_public.php`, base locale), Playwright : ouvrir `#/suivi/entrainement`, choisir une
  tâche, ajouter une photo, deux textes, recharger → tout est là ; retirer un texte, un guide ; console sans erreur.
  Capturer `ecran-reel.png` (deviceScaleFactor 2). Si aucune base locale n'est montable, le dire dans le rapport et
  vérifier au moins le rendu par la maquette branchée sur les vrais templates.

- [ ] **Step 4: Run** tous les tests de la Task 2 et `node --check shared/public/assets/js/app.js shared/public/assets/js/templates.js` — Expected : verts.

- [ ] **Step 5: Commit** `git commit -m "Guides des tâches : bloc de l'assistant d'entraînement et volet de notation"`
