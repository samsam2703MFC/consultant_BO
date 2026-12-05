# Audit Google du community manager des franchisés — plan de travail

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**But :** un bouton « Audit Google » dans le panneau de Trooper (« Créer un post » de l'espace boutique) rend l'audit de la
boutique (Fiche, Classement, Avis), écrit par Trooper sur des faits du serveur, chaque constat avec son geste.

**Architecture :** le cockpit ouvre `GET /visibilite` au jeton de service (sans `connecteur`) et relit Google chaque lundi ;
Troop gagne l'opération de serveur à serveur `audit_google` (outil de fin `rendre_audit`) ; le module Social assemble les
faits (`GET /franchise/assistant/audit` : relevé du cockpit, avis de « Avis Google », produits en vente), demande ses
phrases à Troop, les relit et garde l'audit 24 h ; l'écran `AssistantCM` l'affiche à la place des questions.

**Tech :** PHP 8.3 sans framework (cockpit, Troop, module Social), MySQL / SQLite (tests de Troop), React 19 + TypeScript strict.

**Spec :** `docs/superpowers/specs/2026-12-05-trooper-audit-google-design.md` (approuvée par Sam le 05/12/2026) ;
maquette `docs/maquettes/trooper-audit-google/`.

**Dépôts et branches :** `consultant_BO` (tâches 1 et 2) et `marketing` (tâches 3 et 4), branche `claude/epic-hypatia-09dhyr`
dans les deux. Mise en ligne : tâche 5.

## Global Constraints

- Interface et commentaires en français ; commits atomiques en français.
- Les chiffres, rangs et écarts viennent du serveur ; Trooper n'écrit que des phrases. Aucun chiffre dans une phrase de
  Trooper qui ne soit dans les faits qu'on lui donne (sinon la phrase simple la remplace).
- La boutique vient de la session de l'espace franchisé, jamais de la requête (`sfCmRoute` reçoit `$shop`).
- Module Social : pas de nouvelle table, pas de nouvelle variable d'environnement ; le relevé se lit par l'API du cockpit
  (`BoCockpit::requete`), jamais dans `ceo_app_setting`.
- Cockpit : `erp_cles` seulement par `shared/src/erp_cles.php` ; aucune URL ni jeton en dur ; le jeton d'horloge est en base.
- Pas de badge, de pastille ni de bande de couleur : la couleur du TEXTE porte l'état (`var(--danger)` à faire,
  `var(--green)` bon, `src/styles/global.css`), les explications au survol (`title`).
- Relevé « ancien » au-delà de **14 jours** ; audit gardé **24 h** par boutique (réglage `trooper_audit_<boutique>`) ;
  texte « Pour Google » de **750 caractères** au plus, sans lien.
- Horloge de relecture : **lundi 06:40**, les 4 magasins (environ 32 appels Places par semaine).
- Routes existantes inchangées (chemin, enveloppe, casse) ; la route nouvelle suit la forme des autres `/franchise/assistant/*`,
  écarts notés au registre.
- Tests bloquants du cockpit : `php shared/bin/tests_noms_globaux.php` et `php shared/bin/test_chargement.php`.

## Review Focus

1. **Trooper glisse un chiffre** qu'il n'a pas reçu (« tu as 37 photos ») : la phrase de cette partie est remplacée par la
   phrase simple ; un texte « Pour Google » avec un chiffre inconnu ou un lien est écarté (pas de bouton). Testé en tâche 3.
2. **Une recherche que Google n'a pas lue** (`rang: null`, `erreur`) : la ligne est absente du Classement, jamais comptée
   comme « pas dans les 20 » ; tout illisible → Classement vide et dit. Testé en tâche 3.
3. **Un thème hors saison** (galettes en décembre, période de TF Buddy à venir) ou TF Buddy injoignable : aucune idée de post
   pour lui. Testé en tâche 3.
4. **Un avis que le réseau garde** (rouge, règle `rouges` = `reseau`) : compté dans `reseau`, jamais dans `aRepondre`, et pas
   de bouton « Répondre » quand il n'y a que ceux-là. Testé en tâche 3.
5. **Troop absent ou budget épuisé** : l'audit sort quand même (phrases simples, `raison`), n'est pas gardé 24 h (le
   prochain clic redemande Trooper), et n'a aucun bouton « Copier pour Google ». Testé en tâche 3 ; l'écran en tâche 4.

---

### Task 1 : Cockpit — `/visibilite` au jeton de service, horloge du lundi (consultant_BO)

**Files :**
- Modify : `shared/src/erp_cles.php` (`erpRouteIntegration`, ligne ~88)
- Modify : `marketing/src/visibilite_google.php` (`ep_visibilite` ~281, `wr_visibilite_sync` ~210)
- Modify : `shared/public/api/index.php` (bloc des GET, à côté de `'/visibilite' => ep_visibilite()`, ~727)
- Create : `marketing/bin/visibilite_cron.sh` (copie de `marketing/bin/metadonnee_cron.sh`)
- Modify : `shared/bin/deploy.sh` (`chmod +x` ~748, bloc `/etc/cron.d/cockpit-rapports` ~757-790)
- Modify : `marketing/CLAUDE.md` (ligne « Crons »), et la liste des routes du jeton de service là où elle est écrite
  (`git grep -n "masters/carte" -- '*.md'`)
- Test : `marketing/tests/visibilite/run.php`

**Interfaces :**
- Produces : `GET {cockpit}/visibilite` lisible avec `X-Service-Token` (= `erp_jeton_service`), même réponse que pour le
  siège **sans la clé `connecteur`** : `{lu_le, site, themes:[{cle, nom, requetes}], rayon, ecarts, magasins:[{id, nom,
  ville, langue, placeId, lu_le, fiche:{…, url, photos}|null, erreurFiche, lien, site, ecarts:[{gravite, quoi, detail, ou}],
  rangs:[{theme, modele, requete, rang, total, top:[{nom, placeId, rang, nous}], erreur}], precedent:{lu_le, rangs:{modele: rang}}|null}]}`.
- Produces : `visibiliteVuService(array $v): array`, `visibiliteJeton(): string`, `visibiliteRelireTout(string $un, string $qui): array`
  (rend `['ok' => true, 'magasins', 'appels', 'erreurs']`), `ep_visibilite_cron(): array`.

- [ ] **Step 1 : les tests qui échouent** — en tête de `marketing/tests/visibilite/run.php`, `require __DIR__ . '/../../../shared/src/erp_cles.php';`
  puis :

```php
$eq('jeton de service : GET /visibilite ouvert', true, erpRouteIntegration('GET', '/visibilite'));
$eq('jeton de service : la relecture reste au siège', false, erpRouteIntegration('POST', '/visibilite/sync'));
$eq('jeton de service : l’horloge n’est pas une lecture d’intégration', false, erpRouteIntegration('GET', '/visibilite/cron'));
$v = visibiliteVuService(['connecteur' => ['configure' => true, 'empreinte' => 'AIzaSy…zlkQ'], 'lu_le' => '2026-12-01 08:00', 'magasins' => [['id' => 'hal']]]);
$eq('jeton de service : ni connecteur ni empreinte de la clé', false, array_key_exists('connecteur', $v));
$eq('jeton de service : le reste tel quel', [['id' => 'hal']], $v['magasins']);
```

- [ ] **Step 2 : les lancer** — `php marketing/tests/visibilite/run.php` → ÉCHEC (`visibiliteVuService` inconnue, `/visibilite` refusée).

- [ ] **Step 3 : le code**
  - `erpRouteIntegration` : ajouter `'/visibilite'` à la liste.
  - `visibiliteVuService(array $v): array` : retire `connecteur`. `ep_visibilite()` appelle `visibiliteJeton()` (le sème) et
    rend `erpJetonServiceOk() ? visibiliteVuService($out) : $out`.
  - `visibiliteJeton()` : réglage `ceo_app_setting.visibiliteJeton` (valeur JSON, comme `mdJeton` dans
    `marketing/src/metadonnee.php:176`), semé une fois par `INSERT IGNORE` de `bin2hex(random_bytes(24))`.
  - `visibiliteRelireTout($un, $qui)` : le corps de `wr_visibilite_sync` après la vérification de la clé ; `journalAdd($qui, …)`.
    `wr_visibilite_sync` garde son 422 sans clé, lit `magasinId` et appelle `visibiliteRelireTout($un, 'CEO')`.
  - `ep_visibilite_cron()` : `?jeton=` comparé à `visibiliteJeton()` par `hash_equals` (403 `jeton invalide`, comme
    `ep_md_cron`) ; sans clé Google : 200 `{ok: false, raison: 'Clé Google absente'}` ; sinon `visibiliteRelireTout('', 'Horloge')`.
  - Routeur : `$path === '/visibilite/cron' => ep_visibilite_cron(),` dans le bloc des GET. `accesHorloge` laisse déjà
    passer tout chemin qui finit par `/cron` avec `?jeton=` : rien à y changer (la spec l'y ajoutait) ; `TROOPER_INTERDITS`
    ferme déjà `/cron` à Trooper.
  - `marketing/bin/visibilite_cron.sh` : `metadonnee_cron.sh` avec `visibiliteJeton`, verrou `cockpit-visibilite.lock`,
    `curl -fsS -m 300 "http://127.0.0.1${ALIAS_PATH}/api/cockpit/visibilite/cron?jeton=${JETON}"` ; jeton absent : `exit 0`.
  - `deploy.sh` : `chmod +x "$TARGET_DIR/marketing/bin/visibilite_cron.sh"` et, dans `cockpit-rapports`, un commentaire
    (« Visibilité Google : la relecture des fiches et des rangs, le lundi à 06:40, pour l'audit des boutiques ») puis
    `echo "40 6 * * 1 root ALIAS_PATH=${ALIAS_PATH} ${TARGET_DIR}/marketing/bin/visibilite_cron.sh >/dev/null 2>&1"`.

- [ ] **Step 4 : vérifier**
  - `php marketing/tests/visibilite/run.php` → aucun « ÉCHEC », ligne finale avec 0 échec.
  - `php shared/bin/tests_noms_globaux.php && php shared/bin/test_chargement.php` → OK.
  - `bash -n marketing/bin/visibilite_cron.sh && bash -n shared/bin/deploy.sh` → rien.

- [ ] **Step 5 : docs et commit** — `marketing/CLAUDE.md` (« Crons » : `visibilite_cron.sh`, le lundi), la liste des routes
  du jeton de service ; puis
  `git commit -m "Visibilité Google : GET /visibilite au jeton de service (sans le connecteur), relecture chaque lundi à 06:40"`.

### Task 2 : Troop — opération `audit_google`, outil de fin `rendre_audit` (consultant_BO/trooper)

**Files :**
- Modify : `trooper/src/boutiques.php` (`tr_btq_outils` ~210, `tr_btq_systeme` ~232, nouvelle `tr_btq_audit` après `tr_btq_proposer`)
- Modify : `trooper/public/trooper/api/boutique.php` (le `match ($op)` ~29 et le commentaire d'en-tête)
- Modify : `trooper/src/agent.php` (~396 : texte du résultat de l'outil de fin)
- Modify : `trooper/tests/faux_claude.php` (branche `COMMUNITY MANAGER (MET-26)`, ~146)
- Modify : `trooper/CLAUDE.md` (paragraphe « Le community manager des boutiques »)
- Test : `trooper/tests/boutiques.php` (section nouvelle avant « Le budget du mois », puis le 402 dans cette section)

**Interfaces :**
- Consumes : `tr_btq_client`, `tr_btq_boutique`, `tr_btq_budget`, `tr_btq_humeur`, `tr_btq_portrait`, `tr_btq_phrase_garder`,
  `tr_btq_conversation`, `tr_btq_dire`, `tr_boucle`, `TrRefusApi` (tous existants).
- Produces : op `audit_google`, corps `{op, client, boutique: {id, nom}, faits: {langue, releve, fiche, classement, avis, actions}}`
  (forme des faits : Interfaces de la tâche 3) → 200 `{phrase, fiche, classement, avis, actions: [{theme, google}], humeur,
  portrait, budget, conversation}` ; 402 budget épuisé (aucun appel à Claude) ; 422 sans nom de boutique, ou faits sans
  `fiche`, `classement` ni `avis`.
- Produces : `tr_btq_audit(array $in): array`.

- [ ] **Step 1 : le faux Claude** — dans sa branche `COMMUNITY MANAGER (MET-26)`, avant les propositions : si la dernière
  demande contient `# Audit Google demandé`, appeler `rendre_audit` avec `phrase` « Humeur H$h : ton audit. », `fiche`,
  `classement`, `avis` (« Fiche : à corriger. »…) et, pour chaque `"theme":"…"` d'une action `"genre":"post"` des faits,
  `{theme, google: "Texte Google pour <theme>"}`.

- [ ] **Step 2 : les tests qui échouent** — section `echo "L'audit Google (audit_google, rendre_audit)\n";` dans
  `trooper/tests/boutiques.php` :

```php
$faits = ['langue' => 'nl', 'releve' => ['le' => '2026-12-01 08:00', 'ancien' => false],
    'fiche' => ['ecarts' => [['gravite' => 3, 'quoi' => 'Horaires des fêtes absents', 'detail' => 'Le 24 et le 31.', 'qui' => 'vous']]],
    'classement' => [['theme' => 'cougnous', 'nom' => 'Cougnous', 'requete' => 'koekebrood Halle', 'rang' => 9, 'total' => 20, 'avant' => 12, 'devant' => ['A', 'B', 'C']]],
    'avis' => ['note' => 4.4, 'n' => 60, 'cible' => 4.6, 'aRepondre' => 1, 'reseau' => 1],
    'actions' => [['genre' => 'post', 'theme' => 'cougnous', 'nom' => 'Cougnous', 'requete' => 'koekebrood Halle', 'produits' => [['nom' => 'Koekebrood', 'prix' => '9,50']]]]];
$avant = count($claude());
[$c, $a] = btq(['op' => 'audit_google', 'client' => 'atelier-by', 'boutique' => $corbais, 'faits' => $faits]);
$req = $claude()[$avant] ?? [];
ok('audit : ses phrases et le texte Google de chaque idée, rendus tels quels', $c === 200 && str_starts_with($a['phrase'] ?? '', 'Humeur H')
    && ($a['fiche'] ?? '') !== '' && ($a['actions'][0] ?? null) === ['theme' => 'cougnous', 'google' => 'Texte Google pour cougnous'], json_encode($a, JSON_UNESCAPED_UNICODE));
ok('audit : la demande porte les faits et l’outil rendre_audit (dans la conversation de la boutique)', str_contains(json_encode($req, JSON_UNESCAPED_UNICODE), 'koekebrood Halle')
    && in_array('rendre_audit', array_column($req['tools'] ?? [], 'name'), true) && ($a['conversation'] ?? 0) > 0);
[$c, $v] = btq(['op' => 'voix', 'client' => 'atelier-by', 'boutique' => $corbais]);
$el = array_map(fn($l) => json_decode($l, true), file("$tmp/el.jsonl", FILE_IGNORE_NEW_LINES));   // relu : la liste de la ligne 129 est figée
ok('audit : sa phrase est celle qu’il dit ensuite', $c === 200 && str_contains((string) (end($el)['corps']['text'] ?? ''), 'ton audit'));
[$c] = btq(['op' => 'audit_google', 'client' => 'atelier-by', 'boutique' => $corbais, 'faits' => ['langue' => 'fr']]);
ok('audit sans fiche, classement ni avis : 422', $c === 422);
```

  Et dans « Le budget du mois », juste après le 402 de `proposer` (budget à 0,02) :

```php
[$c, $j] = btq(['op' => 'audit_google', 'client' => 'atelier-by', 'boutique' => $corbais, 'faits' => $faits]);
ok('audit, budget épuisé : 402, sans appel à Claude', $c === 402 && str_contains((string) ($j['erreur'] ?? ''), 'budget du mois') && count($claude()) === $avant);
```

  (`$avant` relu juste avant, comme pour `proposer`.)

- [ ] **Step 3 : les lancer** — `php trooper/tests/boutiques.php` → les nouveaux contrôles échouent (op inconnue).

- [ ] **Step 4 : le code**
  - `tr_btq_outils()` : `proposer_posts` puis `tr_o('rendre_audit', …)` — propriétés `phrase` (1 à 2 phrases, tutoiement, lue à
    voix haute), `fiche`, `classement`, `avis` (1 à 2 phrases chacune), `actions` (tableau de `{theme, google}` : `google`, un
    texte d'actualité pour la fiche Google, dans la langue des faits, 750 caractères au plus, sans lien, ni @, ni #) ;
    requis : `phrase`, `fiche`, `classement`, `avis`.
  - `tr_btq_systeme()` : une puce « Quand on te demande un audit Google : tu rends l'audit par rendre_audit, jamais
    proposer_posts ; aucun chiffre, rang, note ou date qui ne soit dans les faits ; ce que le réseau corrige, tu le dis comme
    tel » ; la puce « autre chose que des posts » devient « autre chose que des posts ou l'audit Google ».
  - Extraire de `tr_btq_proposer` la ligne « # Maintenant … Ton humeur … Ton ton » en `tr_btq_maintenant(array $hum, array $sem): string`,
    utilisée par les deux.
  - `tr_btq_audit(array $in)` : même entrée que `tr_btq_proposer` (client, boutique, nom exigé, budget épuisé → phrase gardée
    puis `TrRefusApi(…, 402, 'budget')`, `tr_moi_poser`) ; `faits` sans `fiche`, `classement` ni `avis` →
    `InvalidArgumentException('faits : rien à auditer')` ; conversation de la séance (`tr_btq_conversation($client, $boutique, $nom, false)`) ;
    la demande dite par `tr_btq_dire` : `# Audit Google demandé`, `tr_btq_maintenant`, les faits en JSON (unicode, 12 000
    caractères au plus), et la consigne (elle doit suffire même si la conversation a été ouverte avant la puce du système) ;
    `tr_boucle($conv, ['role' => 'boutique', 'fin_outil' => 'rendre_audit', 'plafond' => $plafond, 'effort' => 'medium'], null, 4)` ;
    stop `budget` sans sortie → 402 ; phrase vide → `tr_decouper` comme `proposer` ; refus du modèle → « Cet audit, je ne peux
    pas l'écrire maintenant. » ; chaque texte ramené à une ligne (`\s+` → espace), `phrase` 600, parties 400, `google` 750 ;
    `tr_btq_phrase_garder` ; rend la forme de l'Interface.
  - `boutique.php` : `'audit_google' => tr_btq_audit($in),`, la ligne de l'op dans le commentaire d'en-tête, et
    `audit_google` dans le message de l'op inconnue (`default`).
  - `agent.php` : le résultat de l'outil de fin dit `'Reçu : la boutique voit ' . ($nom === 'rendre_audit' ? 'ton audit.' : 'tes propositions.')`.

- [ ] **Step 5 : vérifier** — `php trooper/tests/boutiques.php` → « 0 échoués » ; puis `php trooper/tests/e2e_trooper.php`
  et `php shared/bin/tests_noms_globaux.php && php shared/bin/test_chargement.php` → OK.

- [ ] **Step 6 : docs et commit** — `trooper/CLAUDE.md` (l'op `audit_google`, l'outil `rendre_audit`, compté au budget de la
  boutique) ; `git commit -m "Troop : l'audit Google de la boutique (op audit_google, outil de fin rendre_audit, au budget du mois)"`.

### Task 3 : Module Social — `GET /franchise/assistant/audit` (marketing, `api/social`)

**Files :**
- Modify : `docs/API_REGISTRY.md` (tableau « Module Social : le community manager de Troop dans « Créer un post » », ~398) — d'abord
- Modify : `api/social/src/bootstrap.php` (après `socJetonServiceValide`, ~414)
- Modify : `api/social/src/google.php` (`BoCockpit`, ~338)
- Create : `api/social/src/auditgoogle.php`
- Modify : `api/social/src/api.php` (`require_once` après `assistant.php`)
- Modify : `api/social/src/assistant.php` (`sfCmRoute` ~78 et le commentaire d'en-tête)
- Test : `api/social/bin/tests.php` (section nouvelle à la fin de « Avis Google », juste avant
  `Db::exec('DELETE FROM mar_sa_google_suivi'); Db::exec('DELETE FROM mar_sa_avis_scan');`, quand Halle a ses avis g1 rouge, g2 vert, g3 orange)

**Interfaces :**
- Consumes : tâche 1 (`GET /visibilite`, forme ci-dessus) ; tâche 2 (op `audit_google`) ; existants : `TroopCm::appeler/exiger`,
  `sfCmQui($shop, false)`, `sfCmTroop($d)`, `sfGoogle($shop, ['jours' => 365])`, `socGoogleShopIds()`, `sfCatalogueBrut($shop)`,
  `socTrFenetre($per, $auj)`, `Tfb::get/liste`, `socSetting/socSettingPut`, `sfRegles()`.
- Produces : `socJetonService(): string` (la valeur d'`erp_jeton_service`, `''` sans table ni ligne) ;
  `BoCockpit::entetes(): array` (Accept, Content-Type, puis le cookie du siège s'il est là, SINON `X-Service-Token` si le jeton existe).
- Produces : `GET /franchise/assistant/audit[?relire=1]` →

```
{ le: 'AAAA-MM-JJ HH:MM',
  releve: {le, ancien} | null,            raisonReleve: string | null,
  fiche: {lien: string|null, ecarts: [{gravite, quoi, detail, qui: 'vous'|'reseau'}]} | null,
  classement: [{theme, nom, requete, rang, total, avant: int|null, devant: string[]}] | null,
  avis: {note, n, cible, aRepondre, reseau} | null,
  actions: [ {genre: 'corriger', lien}
           | {genre: 'repondre', n}
           | {genre: 'post', theme, nom, requete, idee, produits: [{nom, prix}], google: string|null} ],
  phrases: {phrase, fiche, classement, avis},       // celles de Trooper, ou les phrases simples
  trooper: {phrase, fiche, classement, avis} | null, raison: string | null,
  humeur?, portrait?, budget? }                     // sfCmTroop($d) quand Troop a répondu
```

- Produces (dans `auditgoogle.php`) : `SF_AG_VERSION = 1`, `SF_AG_GARDE = 86400`, `SF_AG_ANCIEN_JOURS = 14`, `SF_AG_GOOGLE_MAX = 750`,
  `SF_AG_MOTS` (thème → expression, sur le nom et la catégorie du produit : `boulangerie` /pains?|viennoiser|brood|koffiekoek|baguette|brioche|croissant/iu,
  `sandwiches` /sandwich|broodje|garni|panini|wrap/iu, `cougnous` /cougnou|koekebrood|kerstbrood/iu, `galettes` /galette|driekoningen/iu) ;
  `sfAgAudit(string $shop, bool $relire): array`, `sfAgReleve(string $shop): array` (`['magasin' => ?array, 'themes' => array, 'raison' => ?string]`),
  `sfAgFiche(array $m, ?string $urlReputation): array`, `sfAgClassement(array $m, array $themes): array`, `sfAgAvis(string $shop): ?array`
  (avec `url`, retirée de la réponse), `sfAgEnVente(string $shop, string $auj): array` (`[{nom, prix, categorie}]`),
  `sfAgActions(?array $fiche, ?array $classement, ?array $avis, array $enVente): array`, `sfAgChiffresConnus(string $t, array $faits): bool`,
  `sfAgTrooper(array $d, array $faits, array $actions): array` (`['phrases' => …, 'google' => [theme => texte]]`), `sfAgSimples(array $faits): array`.

- [ ] **Step 1 : le registre d'abord** — une ligne `GET /franchise/assistant/audit` dans le tableau du community manager
  (forme ci-dessus en mots ; 24 h par boutique, `relire=1` ; relevé du cockpit au jeton de service ; Troop absent ou budget
  épuisé : phrases simples et `raison` ; écarts : ceux des autres routes de l'espace). Le module Social n'a pas de fichier
  OpenAPI (`docs/openapi/` : media, catalogues, agences) : le registre en tient lieu, comme pour les autres `/franchise/assistant/*`.

- [ ] **Step 2 : les tests qui échouent** — section `echo "  l'audit Google de Trooper (GET /franchise/assistant/audit)\n";`.
  Mise en place : session Halle (`sfSessionOuvrir(['4'], 'Gérant Halle', 'code')`), `socSettingPut('trooper_audit_4', null, false)`,
  règles `rouges` = `reseau` et `voirAvisGoogle` = vrai (remises ensuite), avis de Halle rouverts ET classés à la main
  (`traite_le = NULL` ; `$idG('g1')` rouge, `$idG('g2')` vert, `$idG('g3')` orange : le faux Claude d'avant a pu les classer
  autrement) ; la ligne
  `erp_jeton_service` présente (l'insérer pour la section si elle manque, la retirer ensuite) ; `Tfb::$transport` enveloppé
  (l'ancien rendu pour le reste) : `/shops/4/products/available` gagne `Koekebrood` (catégorie « Fêtes », 9.50, période
  active du jour −5 au jour +20) et `Driekoningentaart` (« Fêtes », 18, période du jour +40 au jour +60), caches
  `tfb_cache_catalogue_4` gardés puis remis ; `BoCockpit::$transport` rend le relevé du magasin `hal` (rapporté à la caisse 4)
  avec `connecteur.empreinte = 'AIzaSy…zlkQ'`, deux écarts (`google` « Horaires des fêtes absents », `site` « Horaires absents
  du site »), et les rangs : `bakkerij Halle` 3, `koekebrood Halle` 9 (précédent 12, `top` : A, B, C, …), `broodjes Halle` 11,
  `driekoningentaart Halle` 0, `broodjeszaak Halle` `rang: null` avec `erreur` ; `TroopCm::$transport` range chaque corps
  reçu dans `$cmAudit` et rend `{phrase: 'Deux choses à corriger.', fiche: 'Tes horaires des fêtes manquent.', classement: 'À « koekebrood Halle », tu es 9e.',
  avis: 'Ta note est sous la cible.', actions: [{theme: 'cougnous', google: 'Koekebrood vers gebakken…'}], humeur, portrait, budget}`.

```php
[$c, $au] = $fr('GET', '/franchise/assistant/audit');
$act = array_column(array_filter($au['actions'] ?? [], static fn ($a) => $a['genre'] === 'post'), null, 'theme');
check('audit : 200, la fiche (écart Google à vous, écart du site au réseau), le lien de la fiche', $c === 200
    && array_column($au['fiche']['ecarts'], 'qui', 'quoi') === ['Horaires des fêtes absents' => 'vous', 'Horaires absents du site' => 'reseau']
    && $au['fiche']['lien'] === 'https://maps.google.com/?cid=1', json_encode($au, JSON_UNESCAPED_UNICODE));
check('audit : le classement tel que relu, les plus faibles d’abord, sans la recherche illisible', array_column($au['classement'], 'requete')
    === ['driekoningentaart Halle', 'broodjes Halle', 'koekebrood Halle', 'bakkerij Halle'] && $au['classement'][2]['avant'] === 12
    && $au['classement'][2]['devant'] === ['A', 'B', 'C'] && $au['classement'][0]['rang'] === 0);
check('audit : une idée de post seulement pour un thème hors du top 3 dont les produits sont en vente (cougnous ; ni galettes à venir, ni sandwiches)',
    array_keys($act) === ['cougnous'] && $act['cougnous']['requete'] === 'koekebrood Halle' && $act['cougnous']['google'] === 'Koekebrood vers gebakken…'
    && array_column($act['cougnous']['produits'], 'nom') === ['Koekebrood']);
check('audit : les avis comptés comme « Avis Google » (le rouge au réseau, l’orange à la boutique) ; Corriger et Répondre',
    $au['avis']['aRepondre'] === 1 && $au['avis']['reseau'] === 1 && $au['avis']['note'] === 4.4
    && in_array('corriger', array_column($au['actions'], 'genre'), true) && in_array(['genre' => 'repondre', 'n' => 1], $au['actions'], true));
check('audit : ni connecteur ni bout de clé Google ; les phrases de Trooper', !str_contains(json_encode($au), 'AIza') && $au['trooper']['classement'] === 'À « koekebrood Halle », tu es 9e.');
check('audit : ce que Troop a reçu — les faits, ni la clé ni une autre boutique', ($cmAudit[0]['op'] ?? '') === 'audit_google' && $cmAudit[0]['boutique']['id'] === '4'
    && $cmAudit[0]['faits']['classement'] === $au['classement'] && !str_contains(json_encode($cmAudit[0]), 'AIza'));
[$c2] = $fr('GET', '/franchise/assistant/audit');
check('audit gardé 24 h : deux lectures, un seul appel à Troop ; relire=1 le refait', $c2 === 200 && count($cmAudit) === 1
    && $fr('GET', '/franchise/assistant/audit', [], ['relire' => '1'])[0] === 200 && count($cmAudit) === 2);
[$c] = $fr('GET', '/franchise/assistant/audit', [], ['shop' => '2']);
check('audit d’une boutique hors session : 403', $c === 403);
```

  Puis, chacun avec `relire=1` et son propre transport (rendre les précédents après) :
  - un chiffre inventé (`fiche: 'Tu as 37 photos.'`) et un texte Google avec `www.` → `phrases.fiche === sfAgSimples(...)['fiche']`
    et `google === null` pour les cougnous, le classement de Trooper gardé ;
  - Troop en 402 → 200, `trooper === null`, `raison` contient « budget », aucun `google`, et la lecture suivante rappelle Troop (pas gardé) ;
  - cockpit injoignable (`[0, '']`) → `releve === null`, `raisonReleve` dite, `fiche` et `classement` null, l'avis et « Répondre » restent ;
  - Halle absente du relevé → `releve === null` avec sa raison ; `lu_le` vieux de 20 jours → `releve.ancien === true` ;
  - `voirAvisGoogle` fermé → `avis === null` et aucune action `repondre` (règles remises ensuite).
  Ranger : transports, `trooper_audit_4`, caches de TF Buddy, `erp_jeton_service` si ajouté.

  Et le jeton vers le cockpit : `unset($_COOKIE[BO_AUTH_COOKIE])` → `BoCockpit::entetes()` contient `X-Service-Token: <jeton>` et
  pas de `Cookie:` ; avec un cookie posé → le cookie et pas de jeton.

- [ ] **Step 3 : les lancer** — depuis `api/social`, `service mariadb start` puis
  `SOCIAL_TEST_DSN="mysql:host=127.0.0.1;port=3306;dbname=social_test;charset=utf8mb4" SOCIAL_TEST_USER=root SOCIAL_TEST_PASS=root php bin/tests.php`
  → les contrôles « audit » échouent (route inconnue).

- [ ] **Step 4 : le code**
  - `socJetonService()` ; `BoCockpit::entetes()`, que `requete` utilise au lieu de construire ses en-têtes.
  - `sfCmRoute` : `GET /franchise/assistant/audit` → `[200, sfAgAudit($shop, !empty($_GET['relire']))]`.
  - `sfAgReleve` : `BoCockpit::requete('GET', '/visibilite')` ; `HttpError` ou code ≠ 200 → raison « Le relevé Google du réseau
    est illisible pour l’instant. » ; le magasin dont `socGoogleShopIds()[id] ?? id` vaut `$shop` ; absent ou sans `lu_le` →
    « Ta boutique n’a pas encore été relue chez Google : le réseau la relit dans Visibilité Google. »
  - `sfAgFiche` : `qui` = `vous` si `ou === 'google'`, sinon `reseau` ; `lien` = l'URL de la réputation, sinon `fiche.url`,
    sinon `https://www.google.com/maps/place/?q=place_id:<placeId>`, sinon null.
  - `sfAgClassement` : les rangs sans `erreur` et non null ; `nom` du thème (`themes[].nom`) ; `avant` = `precedent.rangs[modele] ?? null` ;
    `devant` = les 3 premiers `top` hors `nous` (noms) ; ordre : rang 0 d'abord, puis du plus grand rang au plus petit, puis l'ordre des thèmes.
  - `sfAgAvis` : null si `sfGoogle` est `hidden` ou sa réputation `indispo` ; `note`, `n` (`avis`), `cible` de
    `reputation.magasins[0]` ; parmi les avis non traités rouges et oranges : `responsable === 'franchise'` → `aRepondre`,
    `'reseau'` → `reseau` ; `url` de la fiche.
  - `sfAgEnVente` : les produits de `sfCatalogueBrut` (actifs, prix > 0) ; avec `/shops/{shop}/products/available?include=availability_periods`,
    un produit qui a des périodes n'est en vente que si l'une (`socTrFenetre`) a commencé (`du <= $auj`) ; TF Buddy injoignable → `[]`.
  - `sfAgActions` : `corriger` si un écart est `vous` et le lien existe ; `repondre` si `aRepondre > 0` ; par thème du classement
    dont le meilleur rang est 0 ou > 3 et qui a des produits en vente (`SF_AG_MOTS`) : `post` sur sa recherche la plus faible,
    `idee` = « {nom du thème} : {2 produits au plus} » (aucune promesse de classement), `produits` (3 au plus), `google` null.
  - `sfAgAudit` : garde (`trooper_audit_<shop>`, version, 24 h, sauf `relire`) ; faits `{langue (du magasin, sinon la première
    langue de la Page), releve, fiche, classement, avis (sans url), actions}` ; s'il y a fiche, classement ou avis :
    `TroopCm::exiger(TroopCm::appeler(['op' => 'audit_google', 'faits' => $faits] + sfCmQui($shop, false), 90))` ;
    `HttpError` 402 → raison « Le budget du mois de Trooper est épuisé pour ta boutique : voici l’audit sans ses mots. », autre →
    « Trooper n’est pas joignable : voici l’audit sans ses mots. » ; `sfAgTrooper` relit, `sfAgSimples` complète ; gardé
    seulement quand Trooper a répondu.
  - `sfAgChiffresConnus` (l'algorithme que les tests ne fixent pas) :

```php
// Chaque nombre du texte (« 9e », « 4,4 », « 01/12 » → 9, 4.4, 1, 12) doit figurer dans les faits ou dans les noms des produits.
$n = static fn (string $s): array => array_map(static fn ($x) => (string) (float) str_replace(',', '.', $x),
    preg_match_all('/\d+(?:[.,]\d+)?/u', $s, $m) ? $m[0] : []);
return array_diff($n($t), $n(json_encode($faits, JSON_UNESCAPED_UNICODE))) === [];
```

  - `sfAgTrooper` : chaque partie ramenée à une ligne et coupée (phrase 600, parties 400) ; vide ou `!sfAgChiffresConnus` → la
    phrase simple ; `google` gardé pour un thème des actions `post` seulement, ≤ 750, sans `https?:`, `www.`, `@`, `#`, et chiffres connus.
  - `sfAgSimples` : des phrases tirées des faits (« Deux points à corriger sur ta fiche. » / « Ta fiche est en ordre. » ;
    « Tu es dans les 3 premiers sur N recherches sur M. » ; « Ta note : 4,4 sur 60 avis, la cible du réseau est 4,6. » ;
    sans relevé, sa raison) — mots au choix du constructeur, chiffres des faits seulement.

- [ ] **Step 5 : vérifier** — la recette deux fois de suite sur la même base → « 0 échec(s) » les deux fois.

- [ ] **Step 6 : commit** — `git commit -m "Social : l'audit Google de Trooper pour la boutique (GET /franchise/assistant/audit), relevé du cockpit au jeton de service"`.

### Task 4 : L'écran — « Audit Google » dans le panneau de Trooper (marketing, front)

**Files :**
- Modify : `src/lib/franchise/api.ts` (à côté de `lireAssistant`, ~267)
- Create : `src/views/franchise/AuditGoogle.tsx`
- Modify : `src/views/franchise/AssistantCM.tsx` (états ~146-160, panneau ~353-410, colonne ~634-650)
- Modify : `src/views/franchise/PublierView.tsx` (props ~35, `<AssistantCM …>` ~367)
- Modify : `src/franchise/EspaceFranchise.tsx` (~169 : `<PublierView …>`)
- Modify : `src/views/franchise/GoogleFranchiseView.tsx` (`parametresDeDepart` ~50)
- Modify : `src/views/franchise/publier.css` (règles `.fag__*`, près des `.fcm__*`)

**Interfaces :**
- Consumes : la réponse de la tâche 3.
- Produces : `lireAudit<T>(relire?: boolean)` ; `export interface AuditGoogleData` (la réponse) ;
  `AuditGoogle({ audit, enCours, onRevenir, onRelire, onCreerPost(idee: string), onRepondre() })` ;
  `PublierViewProps.onGoogle?: (query: string) => void` ; `AssistantCMProps.onAvisGoogle?: () => void`.

- [ ] **Step 1 : le code**
  - `lireAudit` : `GET /franchise/assistant/audit?${sh()}` (+ `&relire=1`).
  - `AssistantCM` : bouton `btn btn--sm` « Audit Google » sous `.fcm__dire` (masqué si Trooper est injoignable ; ouvert même
    budget épuisé : l'audit sort alors sans ses mots) ; pendant la lecture la bulle dit « Je relis ta fiche Google… », ensuite
    `phrases.phrase` ; l'humeur, le portrait et le budget reçus mettent le panneau à jour ; la colonne montre `<AuditGoogle>` à la
    place de `questions` / `propositions` tant que l'audit est ouvert ; l'erreur d'API passe par `erreur` comme ailleurs.
  - « Créer ce post » : `setIdee(idee)`, l'audit se ferme, retour aux questions. « Répondre » : `onAvisGoogle`, sinon
    `window.location.assign(adresseEspace('google', 'nonTraites=1'))`. `PublierView` passe `onGoogle` en `onAvisGoogle`,
    `EspaceFranchise` donne `onGoogle={(q) => aller('google', q)}`, appelé avec `'nonTraites=1'`.
  - `GoogleFranchiseView` : `nonTraites` vrai aussi quand `?nonTraites=1`.
  - `AuditGoogle` (maquette `docs/maquettes/trooper-audit-google/2-apres.png`) : en-tête `card fpub__bloc` « Audit Google · {boutique} »,
    « Relu chez Google le JJ/MM » (en `var(--danger)` avec la raison en `title` si `ancien` ; la `raisonReleve` sinon), « Relire »
    et « Revenir aux posts » (`btn--ghost`) ; trois blocs Fiche, Classement, Avis (`fpub__etiquette`, la phrase, puis des
    lignes en grille constat | action, filet `var(--line)`) ; constat en `var(--danger)` (à faire) ou `var(--green)` (bon) ;
    écart `reseau` : « le réseau corrige » en `muted` avec la raison au survol ; avis du réseau : « le réseau y répond » ;
    « Corriger sur Google » ouvre `fiche.lien` (`target="_blank" rel="noopener"`) ; sur la ligne de la recherche d'une action
    `post` : « Créer ce post » et, si `google`, « Copier pour Google » (presse-papiers, puis « Copié : colle-le dans « Ajouter
    une actualité » de ta fiche » avec le lien) et le début du texte en italique sous la ligne (120 caractères) ; rang 0 :
    « pas dans les 20 premiers » ; `avant` : « était Ne au relevé d'avant ». Ni badge, ni pastille.

- [ ] **Step 2 : vérifier** — `npm run typecheck && npm run build` → sans erreur.

- [ ] **Step 3 : commit** — `git commit -m "Créer un post : l'audit Google de Trooper (Fiche, Classement, Avis) et ses gestes"`.

### Task 5 : Mise en ligne et vérification

**Files :** `shared/deploy.trigger` (consultant_BO) ; captures `docs/maquettes/trooper-audit-google/3-en-ligne.png` (marketing).

- [ ] **Step 1 : les deux PR** — pousser les deux branches ; PR consultant_BO vers `claude/new-session-deedox` (avec sa ligne
  ajoutée à `shared/deploy.trigger`), PR marketing vers `main` ; CI verte (`/tmp/claude-0/s/982925837464/scratchpad/attendre_ci.sh <sha>`
  pour marketing).
- [ ] **Step 2 : le feu vert de Sam** — demander explicitement avant toute fusion.
- [ ] **Step 3 : le cockpit d'abord** — fusionner la PR consultant_BO, avancer `claude/deploiement-application-serveur-lmz1bm`
  jusqu'au commit de fusion (`git push origin <sha>:refs/heads/claude/deploiement-application-serveur-lmz1bm`), attendre la livraison ;
  vérifier : l'horloge posée dans `/etc/cron.d/cockpit-rapports` (journal de livraison), `GET /visibilite` sans session → 401,
  et le jeu de Troop en ligne (`op audit_google` derrière le jeton : vérifié par la recette du Social en étape 5).
- [ ] **Step 4 : le Marketing ensuite** — fusionner la PR marketing (`merge_method=merge`, `sha` du dernier commit) ; CI de déploiement verte.
- [ ] **Step 5 : en ligne, à Halle** — Playwright sur `http://185.180.206.46/marketing/franchise/` (boutique 4, session libre),
  appels non-GET vers `/franchise/posts` et `/franchise/assistant/*` bloqués : « Créer un post » → « Audit Google » → les
  trois blocs, le pied « Relu chez Google le … », aucun `AIza` dans la réponse ; si le relevé de Halle manque ou est ancien,
  le dire à Sam (une relecture se lance du cockpit, Visibilité Google). Capture `3-en-ligne.png` à `deviceScaleFactor: 2`, envoyée à Sam.
