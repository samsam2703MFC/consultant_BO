# Visites, lot 1 — Types de visite : plan de construction

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Un onglet « Types de visite » où le siège modifie chaque type (nom, mode sur place / visio / au choix, durée,
annoncée ou inopinée, rapport automatique, profil, actif) ; une visite qui porte son mode, son lien de visio et une copie
gelée de sa checklist ; le lien qui part dans l'ordre du jour et l'invitation.

**Architecture:** Les types restent dans le réglage `visitesTypes` (lu par `vcTypes`, écrit par `PUT /visites/cadre`),
avec deux champs de plus. `con_visite` reçoit trois colonnes (`mode`, `visio_lien`, `checklist`). L'écran est une vue de
plus dans l'assistant de `#/franchises` (`suivi-vals.js` calcule, `suivi-tpl.js` dessine). Les contrôles ne changent pas
dans ce lot : ils restent ceux d'aujourd'hui, montrés en lecture (le lot 2 les met dans TF Buddy).

**Tech Stack:** PHP 8.3 sans framework (PDO via `Db`), JavaScript vanilla sans compilation, tests PHP hors ligne
(`consultant/bin/tests_*.php`, doublure SQLite de `Db`).

**Spec:** `docs/superpowers/specs/2026-12-09-visites-types-controles-rapport-design.md` (§5.1, §5.4, §7 lot 1).
Maquette validée : `consultant/docs/maquettes/types-visite/apres.png` (écrans 1 et 3).

## Global Constraints

- Tables `con_` seulement ; colonnes ajoutées par `ensureVisitesCadre()` (schéma `VC_SCHEMA` passe de 1 à 2), jamais de `DROP`.
- Modes : exactement `sur_place`, `visio`, `au_choix` ; défaut `sur_place` pour les 8 types livrés.
- Une visio est toujours annoncée : refus 422 « Une visio est toujours annoncée » (type `visio` + inopiné, ou visite en visio inopinée) ; une visite inopinée d'un type `au_choix` se fait sur place.
- `rapportAuto` : booléen, faux par défaut ; stocké et montré, sans effet avant le lot 3.
- Lien de visio : vide, ou une adresse `http(s)://` de 500 caractères au plus ; aucun contrôle de l'outil (Meet, Teams, Zoom…).
- Gel : la checklist résolue est copiée dans la visite à sa création ; une visite sans copie lit son type comme aujourd'hui.
- Écran : siège seulement ; pas de badges ni de pastilles (rectangles aux coins arrondis), pas de bande de couleur au bord d'une carte, l'état par la couleur du texte (`docs/DESIGN_SYSTEM.md` §2) ; interface et commentaires en français.
- Aucune URL écrite en dur ; aucun appel à TF Buddy dans ce lot.
- Tests : `php shared/bin/tests_noms_globaux.php`, `php shared/bin/test_chargement.php` (bloquants en CI), puis `php consultant/bin/tests_*.php`.

## Review Focus

1. **Un enregistrement de l'écran qui efface une checklist ou des tâches** : le PUT envoie un type sans `checklist` ou sans `taches` ; on attend que l'existant reste (Task 1, test « un type sans checklist garde la sienne »).
2. **Un type personnalisé perdu** : le PUT remplace toute la liste ; un type absent du corps disparaîtrait. L'écran envoie toujours tous les types (Task 5, étape de vérification) et le serveur refuse un corps qui omet un type réglé (Task 1, test « un type omis est refusé »).
3. **Changer le type d'une visite déjà planifiée** : sa copie gelée doit suivre le nouveau type tant que la visite n'a pas commencé, et ne plus bouger ensuite (Task 2, deux tests).
4. **Un lien de visio piégé** (`javascript:`, texte libre, adresse de 2 000 caractères) : refus 422, jamais écrit dans un courriel ou une invitation (Task 2, test ; Task 3, test du rendu).
5. **Un modèle d'ordre du jour réglé à la main** (« Qui fait quoi ») sans `{visio}` : le lien doit quand même partir (Task 3, test).

---

### Task 1: Le type porte son mode et son rapport automatique

**Files:**
- Modify: `consultant/src/visites_cadre.php` (constantes en tête ; `vcTypes` l.212 ; `vcTypesCourts` l.250 ; `wr_visites_cadre_put` l.395)
- Modify: `consultant/src/suivi.php:2036` (la liste des types de « Qui fait quoi » garde `mode`)
- Create: `consultant/bin/tests_visites_types.php`

**Interfaces:**
- Produces: `const VC_MODES = ['sur_place', 'visio', 'au_choix'];`
- Produces: `vcModeNormalise(mixed $m): string` — une valeur de `VC_MODES`, sinon `'sur_place'`.
- Produces: `vcTypeErreur(array $t): ?string` — `'Une visio est toujours annoncée'` si `mode === 'visio'` et `annoncee === false`, sinon `null`.
- Produces: chaque type de `vcTypes()` et de `vcTypesCourts()` porte `mode` (string) et `rapportAuto` (bool).
- Produces: `PUT /visites/cadre` accepte `copieDe` (code d'un type) sur un type nouveau.

- [ ] **Step 1: Écrire le banc `consultant/bin/tests_visites_types.php`**

Même charpente que `consultant/bin/tests_visites_remise.php` : `Db` sur `sqlite::memory:` avec `fx()` (ajouter la
traduction de `INSERT INTO … ON DUPLICATE KEY UPDATE value = VALUES(value)` en `INSERT OR REPLACE INTO …`), table
`ceo_app_setting (key TEXT PRIMARY KEY, value TEXT)`, `setting()` qui lit cette table (`json_decode`), `body()` sur
`$GLOBALS['corps']`, `journalAdd` muet, `vcApresChangement`/`vcInviter`/`suApresChangement` muets qui comptent leurs
appels. Charger `src/visites.php` puis `src/visites_cadre.php`. Tests :

```php
verifie('un type livré est sur place, sans rapport automatique', vcType('reguliere')['mode'] === 'sur_place' && vcType('reguliere')['rapportAuto'] === false);
$GLOBALS['corps'] = ['types' => tousLesTypes(['bilan' => ['mode' => 'au_choix', 'rapportAuto' => true]])];
wr_visites_cadre_put();
verifie('le mode et le rapport automatique sont gardés', vcType('bilan')['mode'] === 'au_choix' && vcType('bilan')['rapportAuto'] === true);
verifie('un mode inconnu devient sur place', vcModeNormalise('teams') === 'sur_place');
$GLOBALS['corps'] = ['types' => tousLesTypes(['msp' => ['mode' => 'visio', 'annoncee' => false]])];
$r = wr_visites_cadre_put();
verifie('une visio inopinée est refusée', http_response_code() === 422 && ($r['error'] ?? '') === 'Une visio est toujours annoncée');
verifie('rien n’est écrit après un refus', vcType('msp')['mode'] === 'sur_place');
$avant = vcType('production')['checklist'];
$GLOBALS['corps'] = ['types' => tousLesTypes(['production' => ['nom' => 'Production du matin']], sansChecklist: true)];
wr_visites_cadre_put();
verifie('un type sans checklist garde la sienne', vcType('production')['checklist'] == $avant && vcType('production')['nom'] === 'Production du matin');
verifie('un type sans tâches garde les siennes', vcType('production')['nbTaches'] === 5);
$GLOBALS['corps'] = ['types' => array_merge(tousLesTypes([]), [['code' => 'flash_test', 'nom' => 'Flash', 'duree' => 30, 'copieDe' => 'production']])];
wr_visites_cadre_put();
verifie('un type dupliqué reprend la checklist de sa source', vcType('flash_test')['checklist'] == vcType('production')['checklist'] && vcType('flash_test')['nbTaches'] === vcType('production')['nbTaches']);
$GLOBALS['corps'] = ['types' => array_values(array_filter(tousLesTypes([]), fn ($t) => $t['code'] !== 'flash_test'))];
$r = wr_visites_cadre_put();
verifie('un type omis est refusé', http_response_code() === 422 && str_contains($r['error'] ?? '', 'flash_test'));
```

`tousLesTypes(array $changes, bool $sansChecklist = false): array` est une aide du banc : `vcTypesCourts()` + les
changements, avec ou sans la clé `checklist` et `taches`. Remettre `http_response_code(200)` avant chaque appel.

- [ ] **Step 2: Lancer le banc et le voir échouer**

Run: `php consultant/bin/tests_visites_types.php`
Expected: KO sur « un type livré est sur place… » (clé `mode` absente).

- [ ] **Step 3: Implémenter**

Dans `vcTypes` : ajouter `'mode'` et `'rapportAuto'` à la liste des clés reprises du réglage, puis
`$t['mode'] = vcModeNormalise($t['mode'] ?? null); $t['rapportAuto'] = !empty($t['rapportAuto']);`. Dans
`vcTypesCourts` : ajouter `mode` et `rapportAuto`. Dans `wr_visites_cadre_put`, branche `types` :
- `mode` et `rapportAuto` dans `$x` ;
- clé `checklist` absente du type reçu → garder la valeur réglée (`visitesTypes` lu tel quel ; pour la régulière, ne pas toucher `visitesChecklist`) ; même chose pour `taches` ;
- `vcTypeErreur($x)` non nul → `http_response_code(422)`, rendre `['error' => …]` sans rien écrire ;
- un code présent dans `visitesTypes` réglé et absent du corps → 422 `'Type absent de l’envoi : <code>'`, rien écrit ;
- `copieDe: <code>` sur un type nouveau → reprendre `checklist` et `taches` du type source (pour un dupliqué de l'écran).
Dans `suivi.php:2036`, garder `mode` dans chaque type rendu.

- [ ] **Step 4: Lancer le banc et le voir passer**

Run: `php consultant/bin/tests_visites_types.php && php consultant/bin/tests_suivi.php`
Expected: tous `ok`, code de sortie 0.

- [ ] **Step 5: Commit**

```bash
git add consultant/src/visites_cadre.php consultant/src/suivi.php consultant/bin/tests_visites_types.php
git commit -m "Visites : le type porte son mode (sur place, visio, au choix) et son rapport automatique"
```

### Task 2: La visite porte son mode, son lien de visio et sa checklist gelée

**Files:**
- Modify: `consultant/src/visites_cadre.php` (`ensureVisitesCadre`, `VC_SCHEMA` = 2)
- Modify: `consultant/src/visites.php` (`viVisiteLigne` l.477, `wr_visites_post` l.970, `wr_visites_put` l.1005, `viChecklistVisite` l.1218)
- Modify: `consultant/src/suivi.php` (`suChecklistBilan` l.906 lit `viChecklistVisite`)
- Modify: `consultant/public/assets/js/visites.js:1078-1081` (`checklistType` lit d'abord `v.checklist`)
- Test: `consultant/bin/tests_visites_types.php`

**Interfaces:**
- Consumes: `vcType()`, `vcModeNormalise()` (Task 1).
- Produces: colonnes `con_visite.mode VARCHAR(10) NOT NULL DEFAULT 'sur_place'`, `visio_lien VARCHAR(500) NULL`, `checklist MEDIUMTEXT NULL`.
- Produces: `viVisioLien(mixed $u): ?string` — `null` si vide ; l'adresse nettoyée (`trim`) si `http(s)://` valide et ≤ 500 ; lève `InvalidArgumentException('Lien de visio invalide')` sinon.
- Produces: `viModeVisite(array $type, mixed $demande, bool $annoncee): string` — type `sur_place` → `sur_place` ; `visio` → `visio` ; `au_choix` → `$demande` s'il vaut `sur_place` ou `visio`, sinon `sur_place` ; inopinée d'un type `au_choix` → `sur_place`. Une visio inopinée lève `InvalidArgumentException('Une visio est toujours annoncée')`.
- Produces: `vcChecklistAGeler(array $type): ?array` — `null` pour un type dynamique, sinon `$type['checklist']`.
- Produces: `viVisiteLigne()` ajoute `mode` (string), `visioLien` (?string), `checklist` (?array, décodée).
- Produces: `viChecklistVisite(array $v): array` — la copie gelée si `checklist` n'est pas vide, sinon le comportement actuel.

- [ ] **Step 1: Ajouter les tests**

```php
$r = postVisite(['type' => 'reguliere']);                       // aide du banc : corps minimal + wr_visites_post()
verifie('une visite créée est sur place, sans lien', $r['visite']['mode'] === 'sur_place' && $r['visite']['visioLien'] === null);
verifie('sa checklist est gelée', count($r['visite']['checklist']) === count(vcType('reguliere')['checklist']));
$r = postVisite(['type' => 'bilan', 'mode' => 'visio', 'visio_lien' => ' https://meet.google.com/abc-defg-hij ']); // bilan réglé au_choix en Task 1
verifie('au choix : la visio demandée est gardée, le lien nettoyé', $r['visite']['mode'] === 'visio' && $r['visite']['visioLien'] === 'https://meet.google.com/abc-defg-hij');
$r = postVisite(['type' => 'bilan', 'mode' => 'visio', 'annoncee' => false]);
verifie('une visio inopinée est refusée', http_response_code() === 422 && ($r['error'] ?? '') === 'Une visio est toujours annoncée');
foreach (['javascript:alert(1)', 'meet.google.com/abc', 'https://x.test/' . str_repeat('a', 600)] as $mauvais) {
  $r = postVisite(['type' => 'bilan', 'mode' => 'visio', 'visio_lien' => $mauvais]);
  verifie('lien refusé : ' . substr($mauvais, 0, 20), http_response_code() === 422 && ($r['error'] ?? '') === 'Lien de visio invalide');
}
$r = postVisite(['type' => 'suivi']);
verifie('un type dynamique ne gèle rien', $r['visite']['checklist'] === null);
$cree = postVisite(['type' => 'reguliere'])['visite'];
$id = $cree['id'];
reglerChecklistReguliere(ajouterUnPoint: true);                 // aide : PUT /visites/cadre qui ajoute un point
verifie('modifier le type ne change pas une visite déjà créée', viChecklistVisite(Db::row('SELECT * FROM con_visite WHERE id = ?', [$id])) == $cree['checklist']);
putVisite($id, ['type' => 'production']);
verifie('changer le type avant la visite regèle la checklist', ligne($id)['checklist'] == vcType('production')['checklist']);
putVisite($id, ['statut' => 'en_cours']); putVisite($id, ['type' => 'hygiene']);
verifie('une visite commencée garde sa checklist', ligne($id)['checklist'] == vcType('production')['checklist']);
```

- [ ] **Step 2: Lancer le banc et le voir échouer**

Run: `php consultant/bin/tests_visites_types.php`
Expected: KO sur « une visite créée est sur place, sans lien ».

- [ ] **Step 3: Implémenter**

Schéma : dans `ensureVisitesCadre`, `VC_SCHEMA = 2`, ajouter les trois colonnes par `ALTER TABLE con_visite ADD COLUMN`
dans un `try` chacune (comme `type_code`). `wr_visites_post` : lire `mode` et `visio_lien`, appeler `viModeVisite` et
`viVisioLien` avant l'`INSERT` (422 avec le message de l'exception), écrire `mode`, `visio_lien` (null hors visio) et
`checklist` (`json_encode(vcChecklistAGeler($typeDef))`, `JSON_UNESCAPED_UNICODE`). `wr_visites_put` : mêmes champs ; un
changement de `type` sur une visite `planifiee` ou `confirmee` regèle la checklist, jamais au-delà ; passer en
`annoncee = false` une visite en visio → 422. `viChecklistVisite` et `suChecklistBilan` lisent la copie d'abord.
`visites.js` : `checklistType(v)` rend `v.checklist` s'il est un tableau non vide.

- [ ] **Step 4: Lancer les bancs et les voir passer**

Run: `php consultant/bin/tests_visites_types.php && php consultant/bin/tests_visites_remise.php && php consultant/bin/tests_suivi.php && node --check consultant/public/assets/js/visites.js`
Expected: tous `ok`, code 0.

- [ ] **Step 5: Commit**

```bash
git add consultant/src/visites_cadre.php consultant/src/visites.php consultant/src/suivi.php consultant/public/assets/js/visites.js consultant/bin/tests_visites_types.php
git commit -m "Visites : mode, lien de visio et checklist gelée à la création"
```

### Task 3: Le lien de visio dans l'ordre du jour, l'invitation et la page du franchisé

**Files:**
- Modify: `consultant/src/suivi.php` (`suModelesDefaut` l.413, modèle `annonce` ; `suVarsVisite` l.812 ; `suOdjEnvoyer` l.882 ; la page du franchisé, bloc `prochaine` l.1874)
- Modify: `consultant/src/visites_cadre.php` (`vcIcsEvenement`)
- Test: `consultant/bin/tests_suivi.php`, `consultant/bin/tests_visites_types.php`

**Interfaces:**
- Consumes: colonnes `mode`, `visio_lien` (Task 2).
- Produces: variable de courriel `{visio}` : vide hors visio ; en visio, une phrase par langue suivie du lien —
  fr « La visite se fait en visioconférence : », nl « Het bezoek gebeurt via videoconferentie: », en « The visit takes place by video call: », de « Der Besuch findet per Videokonferenz statt: ».
- Produces: `suAvecVisio(array $modele): array` — si le corps n'a pas `{visio}`, l'insère comme paragraphe juste après celui qui contient `{type}` (à la fin s'il n'y en a pas).
- Produces: `prochaine.visio` (?string, le lien) sur la page du franchisé.

- [ ] **Step 1: Ajouter les tests**

Dans `tests_suivi.php` :
```php
$v = ['prevu_le' => '2026-12-16', 'debut_h' => '09:30', 'duree_min' => 120, 'type_code' => 'bilan', 'consultant_nom' => 'Sam V.', 'mode' => 'visio', 'visio_lien' => 'https://meet.google.com/abc-defg-hij'];
$r = suRendre(suAvecVisio(suModeles()['annonce']['fr']), suVarsVisite($v, 'fr', ['points' => []]), 'fr');
verifie('l’ordre du jour en visio donne le lien', str_contains($r['texte'], 'La visite se fait en visioconférence : https://meet.google.com/abc-defg-hij') && str_contains($r['html'], 'href="https://meet.google.com/abc-defg-hij"'));
$r = suRendre(suModeles()['annonce']['fr'], suVarsVisite(['mode' => 'sur_place', 'visio_lien' => null] + $v, 'fr', ['points' => []]), 'fr');
verifie('sur place, rien sur la visio', !str_contains($r['texte'], 'visioconférence') && !str_contains($r['texte'], '{visio}'));
$m = suAvecVisio(['sujet' => 'x', 'corps' => "Bonjour,\n\nType : {type}.\n\nÀ bientôt"]);
verifie('un modèle réglé sans {visio} le reçoit après le type', $m['corps'] === "Bonjour,\n\nType : {type}.\n\n{visio}\n\nÀ bientôt");
verifie('les quatre langues du modèle livré ont {visio}', count(array_filter(['fr', 'nl', 'en', 'de'], fn ($l) => str_contains(suModelesDefaut()['annonce'][$l]['corps'], '{visio}'))) === 4);
```
Dans `tests_visites_types.php` :
```php
$ics = vcIcsEvenement(['id' => 7, 'shop_id' => '2', 'statut' => 'planifiee', 'prevu_le' => '2026-12-16', 'debut_h' => '09:30', 'duree_min' => 120, 'consultant_nom' => 'Sam V.', 'consultant_id' => 'sam', 'type_code' => 'bilan', 'mode' => 'visio', 'visio_lien' => 'https://meet.google.com/abc-defg-hij']);
verifie('l’invitation d’une visio a le lien pour lieu', str_contains(str_replace("\r\n ", '', $ics), 'LOCATION:https://meet.google.com/abc-defg-hij'));
```

- [ ] **Step 2: Lancer les bancs et les voir échouer**

Run: `php consultant/bin/tests_suivi.php; php consultant/bin/tests_visites_types.php`
Expected: KO sur les nouveaux tests (`suAvecVisio` non défini).

- [ ] **Step 3: Implémenter**

Ajouter la ligne `{visio}` après « Type de visite : {type}. » dans les quatre langues du modèle `annonce` ;
`suVarsVisite` rend `visio` ; `suOdjEnvoyer` et l'aperçu de l'ordre du jour passent le modèle par `suAvecVisio` ;
`vcIcsEvenement` : en visio avec un lien, `LOCATION` = le lien et une ligne « Visio : <lien> » en tête de
`DESCRIPTION` (`URL` reste la fiche de la visite) ; la page du franchisé rend `prochaine.visio` et l'affiche
(`consultant/public/suivi/`, une ligne « En visio : <lien> » sous l'heure).

- [ ] **Step 4: Lancer les bancs et les voir passer**

Run: `php consultant/bin/tests_suivi.php && php consultant/bin/tests_visites_types.php`
Expected: tous `ok`.

- [ ] **Step 5: Commit**

```bash
git add consultant/src/suivi.php consultant/src/visites_cadre.php consultant/public/suivi consultant/bin/tests_suivi.php consultant/bin/tests_visites_types.php
git commit -m "Visites : le lien de visio part dans l'ordre du jour, l'invitation et la page du franchisé"
```

### Task 4: L'étape 2 de « Créer une visite » : le mode et le lien

**Files:**
- Modify: `consultant/public/assets/js/suivi-vals.js` (`typeSous` l.75, `nouvelleVals` l.274, `visiteVals` l.343-400)
- Modify: `consultant/public/assets/js/suivi-tpl.js:103-110` (`pasHtml`, `P.cle === 'visite'`)

**Interfaces:**
- Consumes: `t.mode` de chaque type (Task 1) ; `POST /visites` et `PUT /visites/{id}` acceptent `mode` et `visio_lien` (Task 2) ; `v.mode`, `v.visioLien` dans la visite lue.
- Produces: `sv.pas.mode` = `{ fixe: string|null, on: 'sur_place'|'visio', choisirSurPlace(), choisirVisio(), lien: string, setLien(e), sous: string }`.

- [ ] **Step 1: Implémenter les valeurs** (`suivi-vals.js`)

`typeSous` ajoute « · en visio » ou « · au choix » quand le mode n'est pas `sur_place`. Dans `nouvelleVals` : état
`N.mode` et `N.lien` ; mode = celui du type, ou `N.mode` si le type est `au_choix` ; choisir « Inopinée » remet le mode
sur place et choisir « Visio » remet « Annoncée » ; le POST envoie `mode` et `visio_lien`. `sv.pas.mode.sous` en visio :
« Le lien part dans l’ordre du jour et l’invitation. » La fiche de droite : la puce « en visio », et dans la ligne du
franchisé « l’ordre du jour, avec le lien de la visio ». Même chose dans le formulaire de `visiteVals` (`G.mode`,
`G.lien`, envoyés par le `PUT`).

- [ ] **Step 2: Implémenter le gabarit** (`suivi-tpl.js`)

Sous « Le type de visite », une section « Le mode » : le `duo` existant « Sur place » / « Visio » si le type est au
choix, sinon une ligne de texte (« Sur place » ou « En visio ») ; en visio, un champ « Lien de la visio »
(`<input type="url" class="mko-inp">`). Le duo « Inopinée » est désactivé (`disabled`, avec la raison en `title`) en visio.

- [ ] **Step 3: Vérifier**

Run: `node --check consultant/public/assets/js/suivi-vals.js && node --check consultant/public/assets/js/suivi-tpl.js && php shared/bin/test_chargement.php`
Expected: aucune sortie d'erreur, code 0. Puis capture de l'étape 2 (Task 6).

- [ ] **Step 4: Commit**

```bash
git add consultant/public/assets/js/suivi-vals.js consultant/public/assets/js/suivi-tpl.js
git commit -m "Visites : l'étape 2 choisit le mode et prend le lien de la visio"
```

### Task 5: L'onglet « Types de visite »

**Files:**
- Modify: `consultant/public/assets/js/suivi-vals.js` (`valsSvTableau` l.77-131 : l'onglet et l'aiguillage `sel.kind === 'types'` ; nouvelle fonction `typesVals`)
- Modify: `consultant/public/assets/js/suivi-tpl.js` (bouton d'onglet près de « Non signées » l.55 ; nouvelle fonction `tplTypes`)
- Modify: la feuille de style de l'assistant (là où sont les classes `sva-*`), quelques règles `sva-ty-*`

**Interfaces:**
- Consumes: `GET /visites/cadre` (`types`, `profils`), `PUT /visites/cadre` `{ types: [...] }` (Task 1 : tous les types, sans `checklist` ni `taches` ; 422 + `error` lu tel quel).
- Produces: `sv.ongletTypes = { on: bool, ouvrir() }` ; `sv.types = { liste: [{ code, nom, mode, duree, controles, actif, on, choisir() }], edite: {...}, controles: [{ module, libelle, photo, reponse }], nouveau(), dupliquer(), desactiver(), enregistrer(), busy, erreur }`.

- [ ] **Step 1: Implémenter `typesVals(app, sv)`**

Charger `/visites/cadre` par `charge(app, 'svCadre', '/visites/cadre')`. Copie éditable dans `S.svTypesF`
(`{ choisi: code, types: [...] }`, initialisée depuis `d.types` sans `checklist` ni `taches`). « Nouveau type » : code
`t` + base36 de l'heure, nom « Nouveau type », 90 min, sur place, annoncée, profil vide, actif. « Dupliquer » : copie du
type choisi, nom « <nom> (copie) », nouveau code, et `copieDe: <code source>` pour ce type seul (Task 1 reprend sa
checklist et ses tâches). « Désactiver » bascule `actif`.
« Enregistrer le type » envoie **tous** les types de `S.svTypesF.types` ; en cas de 422, `sv.types.erreur` = le message
et rien ne se recharge ; sinon message « Type enregistré » et rechargement forcé de `/visites/cadre` et du tableau.
`controles` : les modules et points du type choisi tels que `d.types` les rend (libellé, photo oui/non, type de réponse
lisible : « OK / écart / N/A », « oui / non », « note 1-5 », « nombre · unité · min à max », « choix · n réponses »,
« texte »), en lecture ; pour un type dynamique, une ligne « les plans ouverts » ou « les non-conformes de la dernière visite ».

- [ ] **Step 2: Implémenter `tplTypes(T, x)` et l'onglet**

Bouton d'onglet « Types de visite » après « Non signées ». La vue suit l'écran 1 de la maquette : à gauche le petit
tableau des types (Type, Mode, Durée, Contrôles ; la ligne choisie en couleur de texte et fond léger) et les boutons
« + Nouveau type », « Dupliquer « … » » ; à droite les réglages en ligne (Nom, Mode en trois choix, Durée, Le franchisé
en deux choix, Rapport automatique en deux choix, Profil en liste, Actif), puis le tableau des contrôles en lecture
groupé par module, puis « Enregistrer le type » et « Désactiver ». Pied : « Les contrôles se modifieront ici avec le lot
suivant ; ils viennent aujourd’hui des réglages du cockpit. » Pas de badge : l'état « inactif » s'écrit en gris.

- [ ] **Step 3: Vérifier**

Run: `node --check consultant/public/assets/js/suivi-vals.js && node --check consultant/public/assets/js/suivi-tpl.js && php shared/bin/tests_noms_globaux.php && php shared/bin/test_chargement.php && php consultant/bin/tests_visites_types.php`
Expected: code 0, tous `ok`.

- [ ] **Step 4: Commit**

```bash
git add consultant/public/assets/js/suivi-vals.js consultant/public/assets/js/suivi-tpl.js <la feuille de style des classes sva->
git commit -m "Visites : l'onglet Types de visite (mode, durée, annoncée, rapport automatique, profil)"
```

### Task 6: Captures, contrat d'API, notes du domaine

**Files:**
- Create: `consultant/docs/maquettes/types-visite/generer.js` (captures « après réel » de l'onglet et de l'étape 2)
- Modify: `consultant/docs/maquettes/types-visite/LISEZMOI.md`
- Modify: `shared/docs/contrat-api.md` (section `/visites`, l.4477 ; tables `con_`, l.5742)
- Modify: `consultant/CLAUDE.md` (une entrée « Types de visite »)

- [ ] **Step 1: Captures**

`generer.js` suit `consultant/docs/maquettes/evaluation-rapide/generer.js` : l'application en ligne en lecture seule
(toute requête autre que GET reçoit `{"ok":true}` sans partir), nos `suivi-vals.js` et `suivi-tpl.js` servis à la
place, la réponse de `/visites/cadre` et de `/suivi/tableau` complétée de `mode` et `rapportAuto` si le serveur en ligne
ne les rend pas encore. Avant de lancer : relire les gestionnaires des GET appelés (`ep_visites_cadre`,
`ep_suivi_tableau`) pour vérifier qu'ils n'écrivent rien en aval. Sorties : `reel-types.png`, `reel-etape2-visio.png`
(deviceScaleFactor 2). Si l'application en ligne refuse la session de capture, le dire dans le LISEZMOI et livrer sans.

- [ ] **Step 2: Contrat et notes**

`contrat-api.md` : `PUT /visites/cadre` (champs `mode`, `rapportAuto`, `copieDe`, les deux refus 422) ; `POST` et
`PUT /visites` (`mode`, `visio_lien`, refus) ; la visite lue (`mode`, `visioLien`, `checklist`) ; colonnes de
`con_visite`. `consultant/CLAUDE.md` : une entrée datée du jour (écran, réglage, colonnes, banc `tests_visites_types.php`).

- [ ] **Step 3: Tous les tests**

Run: `php shared/bin/tests_noms_globaux.php && php shared/bin/test_chargement.php && for t in consultant/bin/tests_*.php; do php "$t" > /tmp/t.out || { echo "KO $t"; tail -5 /tmp/t.out; }; done`
Expected: aucune ligne « KO ».

- [ ] **Step 4: Commit et push de la branche de travail**

```bash
git add consultant/docs/maquettes/types-visite shared/docs/contrat-api.md consultant/CLAUDE.md
git commit -m "Visites : captures, contrat d'API et notes du lot 1 (types de visite)"
git push -u origin claude/ecstatic-einstein-j2wj7c
```

La mise en ligne (ligne dans `shared/deploy.trigger`, PR vers la branche par défaut, avance de la branche de
déploiement) se fait seulement à la demande de Sam.
