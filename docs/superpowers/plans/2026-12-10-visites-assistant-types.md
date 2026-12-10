# Assistant des types de visite — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Donner à chaque type de visite non dynamique un chemin pour recevoir des contrôles : reprendre une checklist TF Buddy dans un type ouvert, et un assistant en 4 étapes qui construit (ou reconstruit) un type et écrit son formulaire dans TF Buddy.

**Architecture:** Deux routes de lecture nouvelles dans `consultant/src/visites_tfb.php` (les checklists TF Buddy et leurs tâches, par `PanelApi`) ; tout le reste est à l'écran, dans un module JS nouveau (`suivi-assistant.js`, son gabarit `suivi-assistant-tpl.js`) branché sur l'onglet « Types de visite ». L'écriture reste celle du lot 2 : `PUT /visites/cadre` pour le type, puis `PUT /visites/types/{code}/formulaire`, puis `PUT /visites/controles/{tache}` pour les réglages changés à l'assistant.

**Tech Stack:** PHP 8.3 sans framework (`Db`, `setting()`, `PanelApi`), SPA du cockpit en JS natif (modules ES, `app.state`/`setState`, gabarits en chaînes), Playwright pour les captures réelles.

**Spec:** `docs/superpowers/specs/2026-12-10-visites-assistant-types-design.md` (maquettes validées : `consultant/docs/maquettes/types-visite/assistant/`).

## Global Constraints

- Lire `CLAUDE.md` (racine) et `consultant/CLAUDE.md` (entrées « Types de visite » et « Formulaires de visite dans TF Buddy ») avant de coder.
- Tout ce qui vient de TF Buddy se lit et s'écrit par son API (`PanelApi`), jamais par SQL.
- Rien n'est écrit dans TF Buddy avant « Écrire dans TF Buddy » (assistant, étape 4) ou « Enregistrer le type » (type ouvert).
- L'écriture TF Buddy est celle du lot 2 (`vtEcrireFormulaire`) et garde sa porte : 409 « Écritures dans TF Buddy fermées : l'essai sur l'environnement de test n'a pas encore conclu. » tant que `visitesTfbOuvert` n'est pas posé ; l'écran affiche ce message tel quel.
- Une tâche du magasin n'est jamais modifiée dans TF Buddy ; sa photo ne descend pas sous ce que la tâche demande (« La tâche TF Buddy demande la photo »).
- Une tâche reprise d'un autre type est la même tâche : rien n'est recréé. La même tâche par deux sources n'apparaît qu'une fois.
- Routes siège seul (comme `/visites/cadre`, hors `ACCES_FRANCHISE`) ; chaque route nouvelle a sa ligne dans `shared/docs/contrat-api.md`.
- Écrans : interface en français, peu de texte, pas de badges ni de pastilles (rectangles aux coins arrondis), jamais de bande de couleur au bord d'une carte ; classes du cockpit (`mko-tab sv-tab sva-ptab sva-ty-tab`, `mko-inp`, `cx-btn prim`, `mko-pied-btn`, `sva-setapes`) ; le rendu suit les maquettes `apres-*.png`.
- Le dépôt et les journaux des Actions sont publics : ni secret, ni jeton, ni téléphone, ni prix.
- Commits sur `claude/ecstatic-einstein-j2wj7c`, sujets « Visites assistant : … », avec les lignes :
  `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>` et `Claude-Session: https://claude.ai/code/session_01BN39E2Km6SeeX1mEMh854f`. Pas de push.
- Bancs à garder verts : `php consultant/bin/tests_visites_tfb.php`, `tests_visites_types.php`, `tests_suivi.php`, `php shared/bin/tests_noms_globaux.php`, `php shared/bin/test_chargement.php`, `node --check` sur chaque JS touché.

## Review Focus

1. TF Buddy refuse la lecture des checklists (401, 5xx, réponse illisible) : la route répond 424 avec un message, l'écran le montre et n'ajoute rien (Task 1, Task 2).
2. La même tâche par deux sources (un type et une checklist, ou deux checklists) : une seule ligne, à la place de sa première source (Task 2 pour l'ajout dans un type, Task 3 pour l'assistant).
3. Une tâche du magasin qui demande la photo : proposée « obligatoire », et l'assistant ne laisse pas descendre sous « obligatoire » (Task 3).
4. L'écriture refusée à l'étape 4 (409 porte fermée, 424, 422) : le message s'affiche, l'assistant reste à l'étape 4 avec tout son état ; relancer ne crée pas un second type (même code) (Task 4).
5. Rien de gardé à l'étape 3 : « Suivant » refusé avec « Un formulaire a au moins un contrôle » ; un nom de type vide ou déjà pris à l'étape 1 : « Suivant » refusé avec la raison (Task 3).

---

### Task 1 : les checklists TF Buddy, en lecture

**Files:**
- Modify: `consultant/src/visites_tfb.php` (après `ep_visites_taches_tfb`)
- Modify: `shared/public/api/index.php` (routes GET, à côté de `/visites/taches-tfb`, l.~1037)
- Modify: `shared/docs/contrat-api.md` (après la ligne `GET /visites/taches-tfb`)
- Test: `consultant/bin/tests_visites_tfb.php`

**Interfaces:**
- Consumes : `vtLireListe(string $path): ?array`, `vtChecklistTaches(int $cl, array &$noms = []): ?array`, `vtTaches(bool $relire = false): array`, `vtControles(array $ids): array`, `vtNorme(string $s): string`, `vcType()`, `vtFormulaireNormalise()`, `VT_CHECKLIST_PREFIXE`, `VT_RECHERCHE_MAX`, `VT_REFUS_TFB`.
- Produces :
  - `ep_visites_checklists_tfb(): array` — `GET /visites/checklists-tfb?q=` → `{checklists: [{checklist: int, nom: string, taches: int, quand: string}], q}` ; au plus `VT_RECHERCHE_MAX`, triées par nom ; les checklists dont le nom commence par `VT_CHECKLIST_PREFIXE` exclues ; `q` vide : les 20 premières par nom. 424 `{error: 'TF Buddy ne rend pas ses checklists.'}` si la lecture est refusée.
  - `ep_visites_checklist_tfb_taches(int $id): array` — `GET /visites/checklists-tfb/{id}/taches?type=` → `{checklist, nom, taches: [{tache, nom, nomNl, actif, photoRequise, sousCategorie, frequence, magasin, dejaDans, photo, reponse, introuvable}], type}` dans l'ordre de la checklist. `photo`/`reponse` : ceux de `con_controle` si la tâche y est ; sinon `photo` = `obligatoire` si `photoRequise`, sinon `aucune`, et `reponse` = `etat`. Une tâche absente du cache relit le cache une fois (`vtTaches(true)`), puis reste avec `introuvable: true`. 424 `{error: 'TF Buddy ne rend pas les tâches de cette checklist.'}` si refusé ; 404 si la checklist n'existe pas dans la liste.

- [ ] **Step 1 : écrire les tests** dans `tests_visites_tfb.php`, avec le double `PanelApi` du banc (réponses par chemin) :
  - `checklists-tfb : cherche sans accents ni casse, exclut « Visite · », trie par nom` — liste simulée `[{id: 31, name: '1.2.03 · Période de Fêtes', tasks: [3 lignes]}, {id: 212, name: 'Visite · Régulière'}, {id: 40, name: '1.1.02 · Ouverture'}]`, `q=fetes` → une seule ligne `{checklist: 31, nom: '1.2.03 · Période de Fêtes', taches: 3}`.
  - `checklists-tfb : refus de TF Buddy → 424 et le message` (double qui rend 401).
  - `checklists-tfb/{id}/taches : ordre de la checklist, magasin, photo proposée` — trois tâches dont une qui demande la photo (`photo: 'obligatoire'`, `magasin: true`) et une inscrite dans `con_controle` (sa photo et sa réponse rendues).
  - `checklists-tfb/{id}/taches : tâche absente du cache relue une fois, puis introuvable` (un seul `GET /tasks` de plus).
  - `checklists-tfb/{id}/taches : dejaDans du type` (`type=regular` dont le formulaire contient la tâche → son module).
  - `checklists-tfb : aucune écriture` (le double n'a vu que des GET ; porte fermée, les deux routes répondent quand même).
- [ ] **Step 2 : lancer** `php consultant/bin/tests_visites_tfb.php` — les nouveaux tests échouent (fonctions absentes).
- [ ] **Step 3 : implémenter** les deux fonctions et leurs routes (`/visites/checklists-tfb` dans le `match` des GET ; `#^/visites/checklists-tfb/(\d{1,10})/taches$#` par `preg_match`). « quand » : un résumé lu tel que TF Buddy le rend (jours, heure) quand la liste le porte, sinon chaîne vide — rien de calculé. Le nombre de tâches : celui que la liste porte, `0` quand elle n'en dit rien.
- [ ] **Step 4 : relancer** `php consultant/bin/tests_visites_tfb.php` — tout vert ; puis `php shared/bin/tests_noms_globaux.php` et `php shared/bin/test_chargement.php`.
- [ ] **Step 5 : contrat** — deux lignes dans `shared/docs/contrat-api.md`, sur le modèle de `GET /visites/taches-tfb`.
- [ ] **Step 6 : commit** « Visites assistant : les checklists TF Buddy en lecture ».

### Task 2 : « Une checklist TF Buddy » dans le type ouvert

**Files:**
- Create: `consultant/public/assets/js/suivi-assistant.js` (valeurs : les calculs purs, puis l'ajout d'une checklist)
- Create: `consultant/public/assets/js/suivi-assistant-tpl.js` (gabarits)
- Modify: `consultant/public/assets/js/suivi-vals.js` (`formulaireVals` : le choix « Une tâche | Une checklist TF Buddy »)
- Modify: `consultant/public/assets/js/suivi-tpl.js` (`formulaireHtml` : le choix et le volet checklist)
- Create: `consultant/docs/maquettes/types-visite/assistant/reel.js` (captures réelles et vérifications, sur le modèle de `../lot2/reel.js`)

**Interfaces:**
- Consumes : routes de Task 1 ; dans `suivi-vals.js` : `charge`, `lu`, `formOrdonne`, `modulesNoms`, `moduleCode`, `norme`, `reponseLib`, l'état `svFormF[code]` (lignes `{k, tache, module, nom, nouvelle}`, `modules`, `noms`).
- Produces (exports de `suivi-assistant.js`, **sans import** : les aides du cockpit arrivent en paramètre `h`, pour éviter un import circulaire avec `suivi-vals.js`) :
  - `moduleDeChecklist(nom: string): {code: string, nom: string}` — le nom sans son numéro de tête (`/^[\d.]+\s*·\s*/`), le code par `h.moduleCode` (passé en 2e paramètre) ; « 1.2.03 · Période de Fêtes » → `{nom: 'Période de Fêtes', code: 'periode_de_f'}` (le code tel que `moduleCode` le rend, 12 caractères au plus).
  - `fusionnerSources(sources: Array<{de: string, lignes: Array<{tache: number|null, module: string, nom: string, nouvelle?: object}>}>): Array<{k, tache, module, nom, nouvelle, de, garde: true}>` — l'ordre des sources puis de leurs lignes ; une tâche déjà vue est sautée (la première source gagne, module compris).
  - `checklistVals(app, code, F, h): object` — le volet : `{q, setQ, etat, resultats: [{nom, taches, quand, ouvrir}], ouverte: {nom, lignes: [{tache, nom, ou, photo, reponse, coche, basculer, modules: [{v, nom, on}], setModule}], ajouter: {n, fn}, fermer}}`. État : `svTyCl = {code, q, ouverte: id|null, coches: {tache: bool}, modules: {tache: code}}`.
  - `tplChecklist(C, x): string` (dans `suivi-assistant-tpl.js`).

- [ ] **Step 1 : vérifications d'abord** — dans `assistant/reel.js` (cockpit local, API simulée au contrat, aucune requête ne sort ; reprendre l'en-tête et le serveur de `../lot2/reel.js`), le geste : Types de visite › Régulière ; « Ajouter » › « Une checklist TF Buddy » ; « fêtes » tapé ; la checklist ouverte ; puis « Ajouter 3 tâches au type ». Vérifications (une erreur arrête le script, code 1) :
  - le volet montre « 1.2.03 · Période de Fêtes » et ses 3 tâches cochées, colonne « Tâche TF Buddy » = « aussi au magasin », photo « obligatoire », module « Période de Fêtes · nouveau » ;
  - après l'ajout, le formulaire à l'écran a 3 lignes de plus dans un module « Période de Fêtes », et aucune requête autre que GET n'est partie ;
  - une 2e reprise de la même checklist n'ajoute rien (« déjà dans le type ») ;
  - la checklist simulée en refus (424) : le message « TF Buddy ne rend pas ses checklists. » s'affiche, rien n'est ajouté.
  Captures : `reel-type.png`, `reel-checklist.png` (à comparer à `apres-type.png`, `apres-checklist.png`).
- [ ] **Step 2 : lancer** `node consultant/docs/maquettes/types-visite/assistant/reel.js` — échoue (le choix n'existe pas).
- [ ] **Step 3 : implémenter** les exports ci-dessus et le branchement dans `formulaireVals` / `formulaireHtml` : « Ajouter » devient « Une tâche | Une checklist TF Buddy » (segment comme le mode du type) ; « Une tâche » garde l'ajout du lot 2 tel quel ; les tâches ajoutées entrent dans `svFormF[code]` (un module nouveau prend son nom dans `noms`, comme « + Module ») ; rien n'est écrit avant « Enregistrer le type ». Une tâche en pause ou introuvable est grisée, non cochable. Le texte d'aide sous le tableau : celui de `apres-checklist.png`.
- [ ] **Step 4 : relancer** `reel.js` — vert ; `node --check` sur les 4 JS touchés.
- [ ] **Step 5 : commit** « Visites assistant : reprendre une checklist TF Buddy dans un type » (avec les deux PNG).

### Task 3 : l'assistant, étapes 1 à 3

**Files:**
- Modify: `consultant/public/assets/js/suivi-assistant.js` (`assistantVals`)
- Modify: `consultant/public/assets/js/suivi-assistant-tpl.js` (`tplAssistant`)
- Modify: `consultant/public/assets/js/suivi-vals.js` (`typesVals` : entrées « + Nouveau type » et « Assistant du type »)
- Modify: `consultant/public/assets/js/suivi-tpl.js` (`tplTypes` : le bouton « Assistant du type » dans l'en-tête ; l'assistant à la place du détail)
- Modify: `consultant/docs/maquettes/types-visite/assistant/reel.js`

**Interfaces:**
- Consumes : Task 2 (`fusionnerSources`, `moduleDeChecklist`, routes de Task 1) ; `editeurVals`, `reglageDe`, `typeBrut`, `stepperHtml` (suivi-tpl.js), `MODE_LIB`, `REPONSES`, `PHOTOS`.
- Produces :
  - État `svAssistant = {etape: 0..3, code: string, existant: bool, type: {code, nom, mode, duree, annoncee, rapportAuto, profil, actif}, sources: {rien: bool, type: code|null, checklists: [id…]}, lignes: [{k, tache, module, nom, nouvelle, de, garde}], modules: [code…], noms: {code: nom}, reglages: {tache: {photo, reponse, score, poids, choix, min, max, unite}}, err: null|{txt, ops}, busy: bool}`.
  - `assistantVals(app, d, h): object|null` — null quand `svAssistant` est absent ; sinon `{etapes, etape, corps (selon l'étape), suivant: {fn, refus: string|''}, precedent, annuler, ajouterModule}`.
  - `tplAssistant(A, x): string`.
  - `assistantOuvrir(app, d, code|null): void` — `null` : un type nouveau (code de `nouveauCode()`), étape 0 ; un code : ce type, étape 1, `sources.type = code` et ses lignes = son `formulaire` (vide s'il n'en a pas).

- [ ] **Step 1 : vérifications d'abord** dans `reel.js`, le geste « + Nouveau type » → « Hygiène renforcée », sur place, 60 min, inopinée → « D'un type » Hygiène et qualité + checklist « fêtes » → étape 3 → une ligne décochée → étape 4 (affichée seulement, l'écriture est Task 4). Vérifications :
  - étape 1 : « Suivant » refusé avec « Le type a besoin d'un nom » (nom vide) et « Un type porte déjà ce nom » (nom d'un type existant) ;
  - étape 2 : le pied dit « N contrôles proposés » = lignes du type source + tâches de la checklist, sans doublon (la simulation met une tâche dans les deux : elle compte une fois) ;
  - étape 3 : lignes groupées par module, « Vient de » (nom du type ou numéro de la checklist), une ligne décochée grisée et toujours visible ; une tâche du magasin qui demande la photo n'offre pas de photo sous « obligatoire » ; tout décocher → « Suivant » refusé avec « Un formulaire a au moins un contrôle » ;
  - « Annuler » ne laisse rien (ni type dans la liste, ni requête d'écriture) ;
  - « Assistant du type » sur Hygiène et qualité ouvre l'étape 2 avec ses contrôles déjà dedans ; sur un type dynamique, le bouton n'existe pas.
  Captures : `reel-assistant-1.png` … `reel-assistant-3.png`.
- [ ] **Step 2 : lancer** `reel.js` — échoue.
- [ ] **Step 3 : implémenter.** Étape 1 : les réglages du type (mêmes champs et mêmes règles que l'éditeur : visio ⇒ annoncée, durée 15 à 480). Étape 2 : trois cases (« De rien », « D'un type de visite » avec sa liste des types non dynamiques, « De checklists TF Buddy » avec la recherche de Task 2 et plusieurs coches) ; les lignes se recalculent par `fusionnerSources` à chaque changement de source, les coches et réglages déjà touchés gardés par tâche. Étape 3 : le tableau de `apres-assistant-3.png` ; poignée et ↑ ↓ comme le formulaire du lot 2 (réutiliser `formDeplacer` / `formDeposer` sur l'état de l'assistant) ; une ligne s'ouvre dans `editeurVals` : pour une tâche existante, seuls photo, réponse, score et poids se changent (gardés dans `reglages`, rien n'est envoyé) ; nom et néerlandais grisés avec « Se change dans Contrôles. » ; une tâche nouvelle (« Ajouter un contrôle », créer) se règle entière comme au lot 2. « + Module » comme au lot 2. Pendant l'assistant d'un type nouveau, la liste des types montre une ligne « brouillon » grisée (rien n'est enregistré).
- [ ] **Step 4 : relancer** `reel.js` — vert ; `node --check`.
- [ ] **Step 5 : commit** « Visites assistant : les étapes Le type, Partir de, Les contrôles ».

### Task 4 : l'étape « Vérifier et écrire », la documentation

**Files:**
- Modify: `consultant/public/assets/js/suivi-assistant.js`, `suivi-assistant-tpl.js`
- Modify: `consultant/docs/maquettes/types-visite/assistant/reel.js`, `LISEZMOI.md`
- Modify: `consultant/CLAUDE.md` (entrée « Formulaires de visite dans TF Buddy » : une phrase sur l'assistant)
- Modify: `shared/deploy.trigger` (une ligne, à l'heure réelle du commit)

**Interfaces:**
- Consumes : Task 3 (`svAssistant`), routes existantes `PUT /visites/cadre` (tous les types, sans `checklist`/`taches`/`formulaire`, `copieDe` pour un type nouveau parti « d'un type »), `PUT /visites/types/{code}/formulaire` (`controles` comme `formCorps`), `PUT /visites/controles/{tache}` ; `refusDe`, `message`, `relireTableau` de `suivi-vals.js` (par `h`).
- Produces : `assistantEcrire(app, d, h): Promise<void>`.

- [ ] **Step 1 : vérifications d'abord** dans `reel.js` (les écritures simulées sont enregistrées et vérifiées) :
  - le résumé de l'étape 4 : type, « Visite · Hygiène renforcée » nouvelle, contrôles et modules, tâches de visite reprises, tâches du magasin, tâches créées — les nombres de la simulation ;
  - « Écrire dans TF Buddy » envoie dans cet ordre : `PUT /visites/cadre` (le type nouveau dedans, `copieDe`), `PUT /visites/types/<code>/formulaire` (les lignes gardées seules, dans l'ordre), puis un `PUT /visites/controles/{tache}` par tâche dont les réglages ont changé à l'étape 3 ; puis l'assistant se ferme, le type est choisi et le message « Type créé, formulaire écrit dans TF Buddy » s'affiche ;
  - simulation 409 au formulaire : le message de la porte s'affiche à l'étape 4, l'assistant reste ouvert avec son état ; « Écrire » à nouveau renvoie `PUT /visites/cadre` avec le **même** code (pas de second type) ;
  - simulation 424 avec opérations : le message et la liste des opérations refusées s'affichent (comme `refusHtml`) ;
  - type existant (« Assistant du type ») : pas de `copieDe`, le même code, « Visite · <nom> » dite existante.
  Capture : `reel-assistant-4.png`.
- [ ] **Step 2 : lancer** `reel.js` — échoue.
- [ ] **Step 3 : implémenter** `assistantEcrire` (bouton désactivé pendant l'envoi ; un refus garde tout et affiche `refusDe` ; après succès : `svAssistant` à null, `svTypesF` et `svFormF[code]` effacés, relecture du cadre et des contrôles). Le résumé et la liste « Ce qui part dans TF Buddy » sont ceux de `apres-assistant-4.png`.
- [ ] **Step 4 : relancer** `reel.js` et les bancs PHP (Global Constraints) — vert.
- [ ] **Step 5 : documentation** — `LISEZMOI.md` : une section « Captures réelles » (les 6 `reel-*.png` et la commande) ; `consultant/CLAUDE.md` : une phrase (assistant, routes de Task 1, fichiers JS, `reel.js`) ; `shared/deploy.trigger` : une ligne (« Visites : assistant des types … ; écritures TF Buddy toujours fermées tant que la porte n'a pas conclu »).
- [ ] **Step 6 : commit** « Visites assistant : vérifier et écrire dans TF Buddy ».
