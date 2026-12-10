# Visites · lot 2 · Formulaires dans TF Buddy — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** le formulaire de chaque type de visite devient une checklist TF Buddy « Visite · <type> » écrite par le cockpit ; le cockpit
garde, par tâche, ce que TF Buddy n'a pas (réponse, score, photo facultative) ; les écrans du lot 1 éditent ces contrôles.

**Architecture:** un module neuf `consultant/src/visites_tfb.php` (préfixe `vt`) porte tout l'échange avec TF Buddy (par `PanelApi`,
compte du cockpit, comme `task_cadre.php`) et la table `con_controle`. Un type garde dans le réglage `visitesTypes` le numéro de sa
checklist et la liste écrite (`formulaire`) ; `vcTypes()` en résout les points sans appeler TF Buddy (cache d'un jour des tâches).
Les visites gèlent la checklist résolue (lot 1, inchangé). Les écrans sont ceux du lot 1 (`suivi-vals.js`, `suivi-tpl.js`).

**Tech Stack:** PHP 8.3 sans framework (`Db`, `PanelApi`, `setting`/`viSettingSet`), SPA en JS vanilla, bancs `php consultant/bin/tests_*.php`
avec doublures (`Db` SQLite, `PanelApi` en mémoire), actions GitHub qui lancent un script sur le serveur par SSH.

**Spec:** `docs/superpowers/specs/2026-12-09-visites-types-controles-rapport-design.md` (§5.2, §5.4, §6, §7 lot 2).
Maquettes validées par Sam le 10/12/2026 : `consultant/docs/maquettes/types-visite/lot2/` (cote-*.png, LISEZMOI.md).

## Global Constraints

- Toute donnée de TF Buddy se lit et s'écrit par son API (`PanelApi`), jamais en SQL.
- Écritures permises dans TF Buddy : les checklists « Visite · … », leurs tâches propres aux visites (créées par le cockpit), leurs
  traductions, l'ajout et le retrait de tâches à ces checklists, la structure « Visites » (section, catégorie, sous-catégories). Une
  tâche que le magasin fait déjà n'est **jamais** modifiée (ni `PATCH /tasks/{id}`, ni `…/active`).
- Une tâche de visite est créée sans fréquence (`frequency` null), sans jour ni heure, et n'est rattachée à aucun niveau de poste
  (aucun appel à `/position-levels/{id}/tasks`). Une checklist « Visite · … » n'a pas de poste (`workstation_id` null) ni d'heure.
- `PATCH /tasks/{id}` remet à zéro ce qu'on n'envoie pas : il part toujours avec **tous** les champs de la tâche relue juste avant
  (`subcategory_id`, `name`, `description`, `priority`, `frequency`, `day_of_week`, `execution_time`, `is_mandatory`, `requires_photo`,
  `product_id`, `is_active`), sauf ceux qu'on change ; `reference_image` omis (le contrat le préserve). Puis relu.
- `PATCH /operational-framework/checklists/{id}` demande le nom complet et efface la description omise : corps complet relu avant.
- Nom de checklist : `Visite · ` + nom du type. Structure : section « Visites », catégorie « Visites », une sous-catégorie par module.
- Si TF Buddy refuse une écriture, rien n'est enregistré côté cockpit pour cette écriture, et l'écran dit ce qui a été refusé ; une
  tâche créée est inscrite dans `con_controle` **dès sa création**, pour qu'un nouvel essai ne la recrée jamais.
- Photo : `aucune` | `facultative` | `obligatoire` ; `obligatoire` si la tâche a `requires_photo` (le cockpit ne descend pas en dessous).
- Réponse : `aucune` ou une clé de `VI_TYPES_REPONSE`. `aucune` = « sans réponse » : ne compte pas dans le score, pas de score ni de poids.
- Écrans : pas de badges ni de pastilles, des rectangles aux coins arrondis, pas de bande de couleur au bord d'une carte
  (`docs/DESIGN_SYSTEM.md` §2) ; siège seulement.
- Tables créées par un `ensure…()` du module et inscrites au registre `consultant/src/con_tables.php`. Routes dans
  `shared/public/api/index.php`, décrites dans `shared/docs/contrat-api.md`. Aucune variable d'environnement nouvelle ; clés dans `erp_cles`.
- Tests sans réseau ni base réelle, sans données inventées en production. Bloquants : `php shared/bin/tests_noms_globaux.php`,
  `php shared/bin/test_chargement.php`.

## Review Focus

1. **Un `PATCH /tasks/{id}` qui efface un réglage** (fréquence, photo, produit, description d'une tâche) : le corps envoyé contient tous
   les champs relus. Test : Task 3, `formulaire : PATCH d'une tâche de visite renvoie tous ses champs relus`.
2. **Une écriture à moitié faite puis relancée** (tâche créée, ajout à la checklist refusé) : le second enregistrement ne recrée pas la
   tâche. Test : Task 3, `formulaire : relance après refus, aucune tâche en double`.
3. **TF Buddy injoignable ou lent pendant qu'on ouvre la tablette ou le tableau** : `vcTypes()` ne fait aucun appel réseau ; il lit
   `formulaire` et le cache. Test : Task 2, `vcTypes : aucun appel au panel`.
4. **Le jeton du compte de test qui écrase celui de production** (`panelApiToken`) : le compte de test ne touche jamais au cache du
   jeton. Test : Task 1, `test : le jeton de production reste en cache`.
5. **L'historique d'un magasin après le passage** : une visite faite avant compare ses points à ceux d'après par la même référence ; un
   point passé dans TF Buddy garde sa référence d'aujourd'hui (`con_controle.ref`). Test : Task 8, `passage : les références d'avant sont gardées`.

---

### Task 1: Vérifier sur l'environnement de test de TF Buddy (porte d'entrée du lot)

Rien d'autre ne s'écrit en production avant que cette tâche n'ait dit « invisible pour les employés ».

**Files:**
- Modify: `shared/src/panel_api.php` (un compte de remplacement, sans cache)
- Create: `consultant/bin/visites_tfb_test.php`
- Create: `.github/workflows/visites-tfb-test.yml`
- Test: `consultant/bin/tests_visites_tfb.php` (créé ici, enrichi ensuite)

**Interfaces:**
- Produces: `PanelApi::utiliser(array $cfg): void` — `$cfg = ['base','phone','password']` ; remplace la configuration pour la durée du
  processus, vide le jeton en mémoire, et **désactive la lecture et l'écriture de `panelApiToken`**. `PanelApi::utiliser([])` n'est pas permis.
- Produces: `vtEssaiTest(array $cfg, ?int $shop): array` dans le script →
  `['ok'=>bool, 'visibleEmployes'=>bool, 'visibleConsultant'=>bool, 'etapes'=>[[quoi, methode, chemin, code]], 'nettoye'=>bool]`.
- Compte de test : clés `erp_cles` **à confirmer par Sam** (défaut : `pil_tfbuddy_test_base`, `pil_tfbuddy_test_phone`,
  `pil_tfbuddy_test_password`), lues par `erpCle()` ; l'option `--cles=<préfixe>` en change le préfixe.

- [ ] **Step 1: Write the failing test** — dans `tests_visites_tfb.php` (doublure `PanelApi` sur le modèle de `tests_categories_sections.php`,
  mais la vraie classe est testée ici pour `utiliser` : charger `shared/src/panel_api.php` avec une doublure de `setting`/`Db` qui
  enregistre les écritures) :
  - `test : utiliser() change la base` : après `PanelApi::utiliser(['base'=>'https://test.tfbuddy.com/api/v1','phone'=>'x','password'=>'y'])`,
    `PanelApi::config()['base'] === 'https://test.tfbuddy.com/api/v1'`.
  - `test : le jeton de production reste en cache` : aucune écriture ni suppression de la clé `panelApiToken` après `utiliser()` puis
    une connexion simulée.
  - `test : essai, rapport` : `vtEssaiTest` contre la doublure (tâche absente de `/employees/{e}/tasks`, présente dans
    `/consultant/shops/{s}/checklists`) rend `visibleEmployes=false`, `visibleConsultant=true`, `nettoye=true`, et ses étapes finissent par
    les `DELETE` de tout ce qu'il a créé, dans l'ordre inverse.
- [ ] **Step 2: Run to verify it fails** — `php consultant/bin/tests_visites_tfb.php` → KO (`utiliser` absent).
- [ ] **Step 3: Implement** `PanelApi::utiliser` (un drapeau statique `$sansCache` court-circuite les lectures et écritures de
  `panelApiToken`) et `consultant/bin/visites_tfb_test.php` : connexion au compte de test ; un magasin de test (le premier de
  `/consultant/shops` sauf `--shop=`) et ses employés ; crée section, catégorie, sous-catégorie « Visites (essai) », une tâche
  « Essai visite · sans fréquence » (`frequency` null, `requires_photo` 1), une checklist « Visite · Essai » sans poste, y ajoute la
  tâche ; relit `/employees/{e}/tasks` pour chaque employé, `/consultant/shops/{s}/tasks`, `/consultant/shops/{s}/checklists`,
  `/shops/{s}/tasks/{t}/eligible-employees` ; supprime tout ; sortie 0 si invisible pour les employés, 3 si visible, 2 si rien n'a pu
  être fait. Sortie standard : un résumé seulement (dépôt public) ; le détail va dans `--rapport=` (dossier privé du serveur).
  Action `visites-tfb-test.yml` sur le modèle de `checklist-periode-fetes.yml` (une seule entrée : `shop`, facultative).
- [ ] **Step 4: Run tests** — `php consultant/bin/tests_visites_tfb.php` → tout ok ; `php shared/bin/tests_noms_globaux.php` ; `php shared/bin/test_chargement.php`.
- [ ] **Step 5: Commit** — `git add shared/src/panel_api.php consultant/bin/visites_tfb_test.php consultant/bin/tests_visites_tfb.php .github/workflows/visites-tfb-test.yml && git commit -m "Visites lot 2 : essai sur l'environnement de test de TF Buddy"`
- [ ] **Step 6: Porte** — mise en ligne de ce seul script (PR, fusion, avance de la branche de déploiement), puis Sam lance l'action.
  **Résultat de la porte (10/12/2026) : en attente, à lancer par Sam** (`visites-tfb-test.yml`, mise en ligne par les PR 596 et 599). Il faut un compte de test
  propriétaire d'un magasin de test chez TF Buddy ; rien n'est conclu avant. Résultat noté dans le plan. `visibleEmployes=true` : arrêt du lot, retour à la conception. `visibleConsultant=true` : à dire à Sam
  (les checklists de visite apparaîtront dans le suivi des checklists du consultant chez TF Buddy).

### Task 2: `con_controle`, lecture des tâches TF Buddy et résolution d'un point

**Files:**
- Create: `consultant/src/visites_tfb.php`
- Modify: `consultant/src/visites_questions.php` (type `aucune`), `consultant/src/visites_cadre.php` (`vcTypes`), `consultant/src/visites.php`
  (`viChecklist`), `consultant/src/con_tables.php`, le chargement du module (là où `visites_cadre.php` est inclus)
- Test: `consultant/bin/tests_visites_tfb.php`

**Interfaces:**
- Produces: `const VT_PHOTOS = ['aucune', 'facultative', 'obligatoire'];`
- Produces: `ensureVisitesTfb(): void` — table `con_controle` : `tfb_task_id INT PRIMARY KEY`, `ref VARCHAR(60) NOT NULL` (unique),
  `module VARCHAR(60) NOT NULL`, `photo VARCHAR(12)`, `reponse VARCHAR(10)`, `choix TEXT NULL` (JSON), `min`, `max` DECIMAL NULL,
  `unite VARCHAR(12) NULL`, `score TINYINT`, `poids TINYINT`, `visite_seule TINYINT` (créée par le cockpit), `nom VARCHAR(190)` (le
  dernier nom lu), `nom_nl VARCHAR(190) NULL`, `modifie_le DATETIME`, `par VARCHAR(120)`.
- Produces: `vtTaches(bool $relire = false): array` — `[taskId => ['id','nom','nomNl','photoRequise'=>bool,'actif'=>bool,'sousCategorie','frequence']]`,
  lu par `GET /tasks` et `GET /tasks/name-aliases` (nl), gardé un jour dans le réglage `visitesTfbTaches` (`['lu'=>date, 'taches'=>…]`) ;
  `$relire` force la lecture. Une lecture refusée rend le cache tel quel.
- Produces: `vtControle(int $taskId): ?array` (ligne de `con_controle` normalisée) et `vtPoint(array $ligneFormulaire): array` — un point
  au format `viPointNormalise` : `ref` = `con_controle.ref`, `libelle`/`libelle_nl` = nom TF Buddy du cache, sinon le nom gardé ;
  `photo` = photo ≠ aucune ; `photoExigee` = photo obligatoire ; `type` = réponse ; plus `tfb` (numéro), `introuvable` (bool).
- Produces: `vtChecklist(array $formulaire): array` — modules (dans l'ordre d'apparition, `id` = code du module) et leurs points.
  `$formulaire = [['tache'=>int, 'module'=>string, 'nom'=>string], …]` (ce que Task 3 écrit dans le type).
- Modify: `vcTypes()` — un type qui porte `formulaire` non vide prend `checklist = vtChecklist($t['formulaire'])` (la régulière aussi) ;
  champs gardés du réglage : ajouter `tfbChecklistId`, `formulaire` à la liste blanche de `vcTypes` et de `wr_visites_cadre_put`
  (un type envoyé sans eux les garde).
- Modify: `viChecklist()` — si le type « reguliere » du réglage `visitesTypes` a un `formulaire`, rend `vtChecklist` de celui-ci (lu dans
  le réglage, sans passer par `vcTypes`).
- Modify: `VI_TYPES_REPONSE` — ajoute `'aucune' => ['fr' => 'Sans réponse', 'nl' => 'Zonder antwoord']` ; `viPointNormalise` met
  `score = false` pour `aucune`.

- [ ] **Step 1: Write the failing tests**
  - `point : tâche du cache` : tâche 4812 `{name:'Frigo vitrine ≤ 4 °C', requires_photo:0}` + `con_controle(ref 'frigo', photo facultative, reponse nombre, unite '°C', min 0, max 4, poids 1)` →
    `vtPoint` rend `ref 'frigo'`, `photo true`, `photoExigee false`, `type 'nombre'`, `unite '°C'`, `min 0`, `max 4`, `tfb 4812`.
  - `point : la tâche demande la photo` : `requires_photo 1` et `photo 'facultative'` en base → `photoExigee true`.
  - `point : sans réponse` : `reponse 'aucune'` → `type 'aucune'`, `score false`.
  - `point : tâche introuvable` : absente du cache → `introuvable true`, `libelle` = nom gardé.
  - `vtChecklist : modules dans l'ordre d'apparition` : formulaire Produit, Hygiène, Produit → deux modules, Produit d'abord avec ses deux points.
  - `vcTypes : aucun appel au panel` : cache vide, `formulaire` réglé → `PanelApi::$lus === []` et la checklist vient des noms gardés.
  - `viChecklist : la régulière suit son formulaire`.
- [ ] **Step 2: Run** → KO.
- [ ] **Step 3: Implement** dans `visites_tfb.php` (aucune lecture réseau hors `vtTaches`).
- [ ] **Step 4: Run** `php consultant/bin/tests_visites_tfb.php`, `php consultant/bin/tests_visites_types.php` (lot 1, toujours 44/0), bloquants.
- [ ] **Step 5: Commit** `Visites lot 2 : con_controle et points résolus depuis TF Buddy`

### Task 3: Écrire le formulaire d'un type dans TF Buddy

**Files:**
- Modify: `consultant/src/visites_tfb.php`, `shared/public/api/index.php`
- Test: `consultant/bin/tests_visites_tfb.php`

**Interfaces:**
- Produces: `vtStructure(array $modules, bool $creer): array` — `[module => subcategoryId]` sous section « Visites » › catégorie
  « Visites », trouvées par leur nom, créées si `$creer` (`POST …/structure/sections`, `…/sections/{id}/categories`,
  `…/categories/{id}/subcategories`).
- Produces: `vtPatchTache(int $id, array $changes): array` — relit la tâche (`GET /tasks`), refuse si elle n'est pas `visite_seule`
  dans `con_controle`, envoie le corps complet (Global Constraints), relit ; `['ok','operations','erreur']`.
- Produces: `vtEcrireFormulaire(string $code, array $controles): array` — `$controles` = liste ordonnée de
  `['tache'=>int|null, 'module'=>string, 'nouvelle'=>['nom','nomNl','photo','reponse',…]|null]`. Étapes : structure ; tâches nouvelles
  (`POST /tasks`, `frequency` null, `priority` 3, `is_mandatory` 0, `requires_photo` = photo obligatoire, `is_active` 1 ; ligne
  `con_controle` aussitôt avec `ref` `t<id>` et `visite_seule` 1 ; nl par `PATCH /tasks/{id}/name-aliases`) ; checklist (créée si le type
  n'a pas `tfbChecklistId`, `tfbChecklistId` écrit aussitôt dans le réglage ; sinon `PATCH` du nom s'il a changé) ; différence avec
  `GET …/checklists/{id}/tasks` : `POST …/tasks` pour les absentes, `DELETE …/tasks/{taskId}` pour celles en trop, puis
  `POST …/tasks/reorder` avec la liste entière ; relecture ; si l'ordre relu est celui demandé, le type reçoit `formulaire` (avec les
  noms lus) ; sinon rien n'est changé dans le type et l'erreur le dit. Rend `['ok','checklist'=>id,'operations','erreur','relu'=>ids]`.
- Route: `PUT /visites/types/{code}/formulaire` `{controles:[…]}` → `vtEcrireFormulaire` ; 422 pour un type dynamique, 404 pour un code
  inconnu, 502 avec `operations` si TF Buddy refuse. Siège seulement (comme `PUT /visites/cadre`).

- [ ] **Step 1: Write the failing tests** (doublure `PanelApi` qui enregistre méthode, chemin, corps et peut refuser une route)
  - `formulaire : premier enregistrement` : type `hygiene` sans checklist, 2 tâches nouvelles + 1 tâche du magasin → ordre des appels :
    structure, 2 × `POST /tasks`, 2 × name-aliases, `POST …/checklists`, 3 × `POST …/tasks`, `POST …/reorder`, relecture ; le type porte
    `tfbChecklistId` et `formulaire` (3 lignes) ; `con_controle` a 2 lignes `visite_seule=1`.
  - `formulaire : une tâche du magasin n'est jamais modifiée` : aucun `PATCH /tasks/{id}` ni `…/active` sur elle.
  - `formulaire : tâche sans fréquence ni niveau` : corps du `POST /tasks` avec `frequency` null ; aucun appel à `/position-levels`.
  - `formulaire : relance après refus, aucune tâche en double` : `POST …/checklists/{id}/tasks` refusé (500) → 502, `formulaire` inchangé ;
    second appel → un seul `POST /tasks` au total pour chaque tâche nouvelle.
  - `formulaire : retrait et ordre` : formulaire existant A,B,C, envoi C,A → `DELETE …/tasks/B`, `reorder` `[C,A]`.
  - `formulaire : PATCH d'une tâche de visite renvoie tous ses champs relus` : `vtPatchTache(id, ['nom'=>'X'])` → corps avec les 11 champs,
    `name` = 'X', les autres égaux à la lecture.
  - `formulaire : ordre relu différent` → `ok false`, type inchangé.
- [ ] **Step 2: Run** → KO.  **Step 3: Implement.**  **Step 4: Run** le banc et les bloquants.
- [ ] **Step 5: Commit** `Visites lot 2 : le formulaire d'un type écrit dans TF Buddy`

### Task 4: Les routes des contrôles

**Files:** Modify `consultant/src/visites_tfb.php`, `shared/public/api/index.php` ; Test `consultant/bin/tests_visites_tfb.php`

**Interfaces:**
- `GET /visites/controles` → `{controles:[{tache, ref, nom, nomNl, module, magasin:bool (pas visite_seule), photo, photoRequise, reponse,
  choix, min, max, unite, score, poids, types:[nom…], introuvable}], lu}` (lit `vtTaches()`, le cache).
- `GET /visites/taches-tfb?q=` → au plus 20 tâches du cache dont le nom contient `q` (sans accents ni casse), avec `dejaDans` (module du type
  demandé par `&type=`), `magasin`, `frequence`.
- `PUT /visites/controles/{tache}` `{photo, reponse, choix, min, max, unite, score, poids, nom?, nomNl?}` → valide (photo ≥ obligatoire si
  `photoRequise` ; `score`/`poids` ignorés si `reponse` = aucune ; choix par `viPointNormalise`), écrit `con_controle` ; `nom`, `nomNl` ou une
  photo qui change `requires_photo` d'une tâche de visite passent par `vtPatchTache` / name-aliases **avant** l'écriture locale ; refusés
  (422) pour une tâche du magasin.
- `POST /visites/controles` `{nom, nomNl, module, photo, reponse, …}` → crée la tâche de visite (structure, `POST /tasks`, nl) et sa ligne ;
  rend la ligne. Ne l'ajoute à aucun type (c'est « Ajouter » dans le type).

- [ ] **Step 1: Tests** : `controles : liste avec types et introuvable` ; `controles : photo sous la tâche refusée` (422 « La tâche TF Buddy demande la photo ») ;
  `controles : tâche du magasin, nom refusé` ; `controles : sans réponse efface score et poids` ; `taches-tfb : recherche sans accents` ;
  `controles : refus TF Buddy, rien d'écrit en base`.
- [ ] **Step 2–4:** KO, implémenter, banc + bloquants.  **Step 5: Commit** `Visites lot 2 : routes des contrôles`

### Task 5: L'onglet « Types de visite » et l'onglet « Contrôles »

Comme `consultant/docs/maquettes/types-visite/lot2/apres-types.png` et `apres-controles.png`.

**Files:** Modify `consultant/public/assets/js/suivi-vals.js`, `consultant/public/assets/js/suivi-tpl.js`, `shared/public/assets/css/app.css`

**Interfaces:**
- Consumes: Task 3 `PUT /visites/types/{code}/formulaire`, Task 4 routes.
- Produces (vals) : `typesVals` gagne `controles` par ligne `{tache, libelle, magasin, photo, reponse (texte), score (×n | —), module,
  ouvert, introuvable}`, `ouvrir(tache)`, `monter/descendre` (glisser-déposer par poignée, et clavier), `ajouterModule()`,
  `recherche{q, resultats, ajouter(tache), creer()}`, `enregistrer()` qui appelle la route du formulaire puis relit ; `controlesVals`
  (onglet Contrôles : filtres texte, module, type ; `nouvelle()`, `tacheMagasin()`).
- Libellés : colonnes « Contrôle · Tâche TF Buddy · Photo · Réponse · Score » ; « visite seulement » / « aussi au magasin » ; « sans
  réponse » ; pied « Checklist TF Buddy « Visite · <type> » n° <id> · écrite et relue le <date> à <heure> · <n> tâches dans l'ordre. » ;
  ligne ouverte : Néerlandais, Photo (Aucune / Facultative / Obligatoire), Réponse, Unité/de/à (nombre), choix (choix/multi), Score ; aide
  « Le nom, la photo et le néerlandais sont ceux de la tâche TF Buddy n° <id> : les changer ici les change chez TF Buddy. » (tâche de
  visite) ou « Tâche du magasin : nom et photo se changent dans TF Buddy. » (tâche du magasin, champs grisés).
- Un type dynamique garde le texte du lot 1. Un type sans formulaire montre ses points d'aujourd'hui en lecture avec « Pas encore dans
  TF Buddy : le passage des types (Task 8) l'y écrira. »

- [ ] **Step 1: Tests** — un banc JS sans navigateur n'existe pas pour ces écrans : vérifier par `node --check` des deux fichiers et par les
  captures de Step 4 (hors ligne, `consultant/docs/maquettes/types-visite/lot2/generer.js` adapté en `reel.js`, API simulée).
- [ ] **Step 2: Implement.**
- [ ] **Step 3: Run** `node --check consultant/public/assets/js/suivi-vals.js consultant/public/assets/js/suivi-tpl.js` et les bloquants.
- [ ] **Step 4: Captures** `reel-types.png`, `reel-controles.png` dans `consultant/docs/maquettes/types-visite/lot2/`, comparées aux maquettes.
- [ ] **Step 5: Commit** `Visites lot 2 : écrans des contrôles`

### Task 6: La tablette — le contrôle « sans réponse »

Comme `apres-tablette.png`.

**Files:** Modify `consultant/public/assets/js/visites.js`, `consultant/src/visites.php` (`wr_visites_reglages_put`) ; Test `consultant/bin/tests_visites_tfb.php`

**Interfaces:**
- `reponseHtml` : `type 'aucune'` → aucun bouton ; à droite « vu : la photo suffit » quand une photo est prise, sinon un bouton « Vu »
  (`etat 'ok'`) si le point n'a pas de photo. Comptes (`l.2092`, `l.3522`) : un point `aucune` est fait quand sa photo est prise (photo
  exigée) ou quand il est vu ; il n'entre jamais dans le score (`scoreDe`) ni dans les écarts.
- `PUT /visites/reglages` : si la régulière a un `formulaire`, un envoi qui change `checklist` est refusé (422 « Le formulaire de la
  Régulière se règle dans Types de visite ») ; photos du jour, charte et seuils restent réglables.
- Côté serveur, `viScoreVisite` ignore les points `aucune` (même règle que la tablette).

- [ ] **Step 1: Tests** : `score : un point sans réponse ne compte pas` ; `réglages : checklist de la régulière refusée quand elle a un formulaire`.
- [ ] **Step 2–4:** KO, implémenter, banc + `node --check consultant/public/assets/js/visites.js` + bloquants.
- [ ] **Step 5: Commit** `Visites lot 2 : contrôle sans réponse sur la tablette`

### Task 7: Les photos à envoyer avant une visio

Comme `apres-page-franchise.png` et `apres-courriel.png`. Liste : **les contrôles qui ont une photo** (facultative ou obligatoire), comme sur
la maquette validée ; la règle est dans une seule fonction (`suPhotosAvantVisio`) pour pouvoir la restreindre aux seules obligatoires.

**Files:** Modify `consultant/src/suivi.php`, `consultant/public/suivi/suivi.js` ; Test `consultant/bin/tests_suivi.php`

**Interfaces:**
- `suPhotosAvantVisio(array $v): array` — pour une visite en visio, les points à photo de sa checklist gelée (`viChecklistVisite`),
  `[['ref','libelle'(langue du magasin),'recue'=>bool]]` ; `recue` = une ligne `con_visite_photo` `genre 'avant_visio'` pour ce `point_ref`.
- `prochaine.photos` (page du franchisé) et `prochaine.photosAvant` (date : la veille de la visite).
- `POST /suivi/franchise/photo-visio` `{shop, jeton, visite, ref, data, client_id}` → `viPhotoEnregistrer` (`genre 'avant_visio'`,
  `visite_id`, `point_ref`) ; 403 lien, 404 visite ou point inconnus, 409 visite pas en visio ou déjà faite ; idempotent par `client_id`.
- Modèle `annonce` : variable `{photos}` (4 langues), vide hors visio ; phrase fr « Avant la visio, envoyez ces {n} photos sur votre page (le
  lien en bas de ce courriel) : » puis une ligne « · <libellé> » par photo. Ajouter `photos` aux `vars` du modèle.
- Les photos reçues arrivent dans la visite comme celles de la tablette (même `point_ref`) : la checklist de la visite les montre.

- [ ] **Step 1: Tests** : `visio : photos à envoyer, une reçue` ; `visio : photo refusée hors visio (409)` ; `visio : même client_id, une seule photo` ;
  `annonce : {photos} vide sur place, listé en visio`.
- [ ] **Step 2–4:** KO, implémenter, `php consultant/bin/tests_suivi.php` (171 + nouveaux) + `node --check consultant/public/suivi/suivi.js` + bloquants.
- [ ] **Step 5: Commit** `Visites lot 2 : photos à envoyer avant une visio`

### Task 8: Le passage des 8 types dans TF Buddy

**Files:** Create `consultant/bin/visites_types_tfb.php`, `.github/workflows/visites-types-tfb.yml` ; Test `consultant/bin/tests_visites_tfb.php`

**Interfaces:**
- `vttPlan(array $types): array` — pour chaque type non dynamique, ses points actuels (`vcTypes()` avant passage : régulière comprise,
  réglages `visitesChecklist` et `visitesTypes` pris en compte) → `controles` pour `vtEcrireFormulaire` : un point = une tâche de visite
  nouvelle (`nom` = libellé, `nomNl`, `module` = nom du module, `photo` = `obligatoire` si `photoExigee`, `facultative` si `photo`,
  sinon `aucune`, `reponse` = son type, choix, bornes, score, poids) ; **un même `ref` dans plusieurs types = une seule tâche** ;
  `con_controle.ref` = le `ref` d'aujourd'hui.
- Script : sans option, essai (rien n'est écrit, la sortie a la forme de `apres-essai.png`) ; `--appliquer` écrit type par type (Task 3),
  s'arrête au premier refus ; relancé, il reprend sans rien doubler (une tâche se retrouve par `con_controle.ref`). Sortie 0 / 1 / 2 comme
  `checklist_periode_fetes.php` ; détail dans `--rapport=` ; résumé seul à l'écran.
- Action : `action` = `essai` | `ECRIRE`, sur le modèle de `checklist-periode-fetes.yml`. N'est lancée qu'après la porte de Task 1.

- [ ] **Step 1: Tests** : `passage : 77 tâches pour les 6 types livrés` (à partir de `vcTypesDefaut()` et `viChecklistDefaut()`) ;
  `passage : les références d'avant sont gardées` ; `passage : un ref partagé crée une seule tâche` ; `passage : relance, rien en double` ;
  `passage : essai n'écrit rien` (`PanelApi::$ecrits === []`).
- [ ] **Step 2–4:** KO, implémenter, banc + bloquants.  **Step 5: Commit** `Visites lot 2 : passage des types dans TF Buddy`

### Task 9: Documentation, captures et mise en ligne

**Files:** `shared/docs/contrat-api.md` (les routes des Tasks 3, 4, 7), `consultant/CLAUDE.md` (entrée « Formulaires de visite dans TF Buddy »,
10/12/2026), `consultant/src/con_tables.php` (déjà en Task 2 : vérifier), `consultant/docs/maquettes/types-visite/lot2/LISEZMOI.md` (section
« Après réel »), `shared/deploy.trigger` (une ligne), ce plan (résultat de la porte de Task 1).

- [ ] **Step 1:** écrire les documents ; captures réelles (Task 5) jointes.
- [ ] **Step 2:** tous les bancs : `php shared/bin/tests_noms_globaux.php`, `php shared/bin/test_chargement.php`, `php consultant/bin/tests_visites_tfb.php`,
  `php consultant/bin/tests_visites_types.php`, `php consultant/bin/tests_suivi.php`, et les autres `consultant/bin/tests_*.php` (échecs d'avant le lot à part).
- [ ] **Step 3:** commit, PR vers `claude/new-session-deedox`, fusion, avance de la branche de déploiement, suivi de `deploy.yml`.
- [ ] **Step 4:** Sam lance `visites-types-tfb.yml` en essai, valide la liste, puis en `ECRIRE`. Conflits tranchés par Sam le 10/12/2026 (`VTT_RESOLUTIONS`) : Ouverture › `tenues_ouverture`, `prix_ouverture`, `obligatoires_ouverture`, `materiel_ouverture` ; Client mystère › module `mystere`.

## Ordre et dépendances

Task 1 est une porte : mise en ligne seule, lancée par Sam, avant toute écriture en production. Tasks 2 → 3 → 4 → 5 se suivent (chacune
consomme les interfaces de la précédente). Tasks 6 et 7 ne dépendent que de Task 2. Task 8 dépend de Task 3. Task 9 en dernier.
