# Suivi franchisé — plan 2 sur 4 : les écrans du cockpit Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** La page « Suivi franchisé » (`/suivi-franchise/`) du cockpit : son rail, ses écrans (dossiers, le dossier avec son moteur d'étapes, countdown et tâches, agenda, formation, formateurs, régler l'application, examens, renouvellements, équipes, réglages) et les routes de session qui leur manquent — sans que rien ne change pour personne tant que `sf.actif` ≠ `'1'`.

**Architecture:** Les règles du parcours d'après la signature (cases, délais, règles d'étape, envois d'étape) passent du navigateur du CRM au SERVEUR du cockpit (`formation/src/suivi_franchise/etapes.php`, `fil.php`, `reglages.php`, espace de noms `SuiviFranchise`), branchées dans `sfRoute` ; les écrans sont une page autonome en JavaScript sans compilation (un fichier noyau `sf.js` + un fichier par groupe d'écrans), au design system du cockpit, qui appelle son API à côté d'elle (`api/cockpit/formation/suivi-franchise/…`). Les écrans du CRM (`VueCountdown.tsx`, `VueAppMobile.tsx`, `AssistantApplication.tsx`, `VueGuides.tsx`, `AssistantContrat.tsx` après la signature) sont réécrits SANS changer ce qu'ils font, sur les routes portées au plan 1.

**Tech Stack:** PHP 8.3 sans framework, MySQL 8 / MariaDB (`atelierby_db`) ; HTML / CSS / JavaScript sans compilation ; Playwright (Chromium déjà installé) pour les captures.

**Spec:** `docs/superpowers/specs/2026-12-12-suivi-franchise-design.md` (§ « Le cockpit Suivi franchisé », « Décisions prises après la relecture », « Les données »). Maquette : `formation/docs/maquettes/suivi-franchise/` (01, 02, `rail.js`, `sf.css`). Plan 1 (fait) : `docs/superpowers/plans/2026-12-12-suivi-franchise-1-serveur.md`. Relevé des conventions des pages : `.superpowers/sdd/2026-12-12-suivi-franchise-2-ecrans/conventions.md` (copie du relevé du 12/12 ; à lire avant toute tâche d'écran).

## Global Constraints

- Code serveur : `namespace SuiviFranchise;` dans `formation/src/suivi_franchise/` ; tables `for_` seulement ; le cockpit ne lit AUCUNE table `crm_` hors de `reprise.php` (`php formation/bin/sf_port_verifier.php` doit rester vert) ; données du CRM par `sf_crm()` (jeton de service).
- Aucun ancien nom renommé (`crm_cdn_*`, `crm_fmt_*`, `crm_exam_ouverture`, `crm_exam_passage`, `crm_gd_*`) dans `*/src`, `*/bin` ; aucune fonction globale nouvelle hors préfixe `sf` (`php shared/bin/tests_noms_globaux.php`).
- Toute route de session passe par les gardes de `sfRoute` (siège, identité vérifiée, `sf.actif`, migration). Seules s'ajoutent à `sfRoutePermiseEteinte` : `GET /config`. Une écriture porte `sf_par()` (« nom · fonction »).
- Un dossier se désigne dans l'URL par `for_sf_dossiers.id` ; les routes portées (countdown, formation, examens, guides) se désignent par le NOM du dossier (`prospect`) — la page le lit dans le dossier.
- Page : `formation/public/suivi-franchise/` ; JavaScript sans compilation, sans framework ; `const API = 'api/cockpit/formation/suivi-franchise'` (relatif) ; garde `assets/js/garde.js` `data-api="api/cockpit" data-siege="1"` ; aucune adresse en dur (CRM, cockpit, portail : `GET /config`).
- Design system v2 (`docs/DESIGN_SYSTEM.md`) : Gotham 400 / 700 seulement (700 : entrée de rail active, chiffres-clés ≥ 22 px, PIN), gris chauds, bordeaux `#8D1D2C` pour UNE action principale par écran, sélection et focus ; badges rectangles 6 px dans une colonne de largeur FIXE (`width` + `flex: 0 0 auto`) ; aucune pilule (999 px), aucune ombre, aucune bande colorée sur le bord d'une carte ou d'une ligne (sélection = fond `rgba(141,29,44,.08)`) ; aucun emoji en couleur.
- Aucun texte d'aide à l'écran (pas de « Cliquez… », pas de paragraphe d'introduction) : une explication va dans un `title=` ; restent les alertes qui disent un état réel avec leur remède, les données, les états vides courts.
- Textes de l'interface en français ; textes envoyés au franchisé dans SA langue (FR / NL / EN, `tr_text`) ; jamais de français en silence (non traduit = pas d'envoi, dit à l'écran).
- Tests serveur : `SF_TEST_DSN='mysql:unix_socket=/run/mysqld/mysqld.sock;dbname=sf_test' SF_TEST_USER=sf SF_TEST_PASS=sf php formation/bin/tests_suivi_franchise.php` ; aussi `php shared/bin/tests.php`, `php shared/bin/test_chargement.php`, `php shared/bin/tests_noms_globaux.php`, `php shared/bin/tests_cles_acces.php`, `php formation/bin/sf_port_verifier.php`.
- Commits : branche `claude/suivi-franchise` (consultant_BO) ; fin de message `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>` + `Claude-Session: https://claude.ai/code/session_01BN39E5RVDhHt4DRHvTLMkV` ; aucun nom de modèle dans le code ni les commits. Aucune mise en ligne dans ce plan.

## Review Focus

- **Identité absente** : page ouverte sans `?de=` valide ni cookie `sf_qui` ni mot de passe en service ⇒ chaque route répond 401 `identite` ; la page doit afficher l'écran « Ouvrez le Suivi franchisé depuis le CRM » (avec le lien du CRM s'il est connu) et ne jamais boucler ni montrer un écran vide. Test : captures (Task 6), cas « sans identité ».
- **Module éteint** : `sf.actif` ≠ `'1'` ⇒ `GET /config` rend `actif: false` et la page montre « Le Suivi franchisé n'est pas encore en service » sans appeler d'autre route. Test serveur Task 1 + capture Task 6.
- **Valider deux fois** (double clic, deux onglets) : la même étape ne doit pas avancer de deux crans ni envoyer deux e-mails. `POST /dossiers/{id}/valider` porte l'étape attendue (`etape`) ; une autre ⇒ 409 `etape` sans rien écrire ni envoyer. Test Task 3.
- **Langue sans traduction** : un franchisé NL dont l'e-mail d'étape n'a pas de version NL ⇒ l'aperçu le dit (`mail.traduit: false`), l'envoi de l'e-mail ne part pas, l'étape avance quand même si on confirme « sans e-mail ». Test Task 3.
- **Étape supprimée ou déplacée dans les réglages** alors que des dossiers y sont : leurs index, dates, cases et `delai_depuis` suivent (aucune date rattachée à la mauvaise étape) ; un dossier posé sur une étape supprimée passe à la suivante. Test Task 5.

## Hors de ce plan (plan 4, à noter au registre)

- L'e-mail de la PREMIÈRE étape du suivi part au passage de relais (le CRM le déclenche) : ici, valider l'étape `i` envoie l'e-mail de l'étape `i + 1`, comme au CRM.
- Le lien « Ouvrir dans le Suivi franchisé ↗ » signé du CRM, la pastille de la fiche, `sf.actif = '1'`.

---

### Task 1: Lire les dossiers — la règle des cases, des délais et des règles d'étape

**Files:**
- Create: `formation/src/suivi_franchise/etapes.php`
- Modify: `formation/src/suivi_franchise/schema.php` (colonnes `etape_idx INT NULL`, `tags VARCHAR(255) NULL` dans le `CREATE TABLE for_sf_fil`)
- Modify: `formation/src/suivi_franchise/socle.php` (`sf_fil` : paramètre `?int $etape = null`, écrit `etape_idx` et `tags` joints par virgules)
- Modify: `formation/src/suivi_franchise/routes.php` (branche `sf_dossiers_route`, `GET /config` permise éteinte)
- Test: `formation/bin/tests_suivi_franchise.php`

**Interfaces:**
- Consumes: `ensureSuiviFranchise()`, `sf_qui()`, `sf_crm_url()`, `gd_etat(string $prospect)`, `gd_regles()`, `cdn_projets()`, `fmt_etat_formation()`, `exm_etat()`, `setting()`.
- Produces (namespace `SuiviFranchise`) :
  - `sf_etapes(): array` — les étapes actives triées (`position, id`), chacune `['id','nom','couleur','jalons'=>[{k,label,type,requis}],'delaiMin'=>?int,'delaiUnite'=>'jours'|'mois','delaiDepuis'=>?int,'owners'=>string[],'mailObjet','mailCorps','smsCorps']`.
  - `sf_date_etape(array $dossier, int $i): string` — `etape_dates[$i]`, `''` si absente ; `$i === -1` ⇒ `signe_le`.
  - `sf_delai(array $etape, array $dossier, int $i): ?array` — `null` sans délai ; sinon `['n','unite','ref','depuis'=>'AAAA-MM-JJ'|'','des'=>'AAAA-MM-JJ'|'']`. Référence : `delaiDepuis` ≥ 0 et < `$i` ⇒ cette étape ; `-1` ⇒ la signature (`signe_le`) ; `null` ⇒ `$i - 1`, et `-1` (la signature) quand `$i === 0`. Mois = même jour du mois suivant, ramené au dernier jour du mois (31/01 + 1 mois = 28/02 ou 29/02).
  - `sf_cases(array $dossier, int $i, array $fil): array` — une entrée par jalon `['k','label','type','requis','fait'=>bool,'auto'=>bool,'at','par','mot','valeur']`. Type `mail` = AUTO : une ligne de `$fil` sortante, canal email, `statut` `envoye`, `etape_idx === $i + 1`… voir la règle ci-dessous ; `resume` = une note de `$fil` d'`etape_idx === $i` et étiquette `resume:<k>` ; tous les autres types (`case`, `presence`, `remis`, `montant`, et `rdv`, `formulaire`, `immersion`, `franchises` qui n'ont pas de source dans le cockpit) = cochés à la main (`jalons_etat[$i][$k]`), `auto: false`. Règle `mail` : l'e-mail de l'étape `$i` est celui parti à la validation de l'étape `$i - 1` (`etape_idx` de la ligne = `$i`) ; pour `$i === 0`, n'importe quel e-mail sortant parti depuis `signe_le`.
  - `sf_quoi_guides(array $etape, int $i, array $etapes): ?string` — `'examen'` si le nom contient le mot « examen » ou « journée test » (casse et accents ignorés) ; `'ouverture'` si le nom COMMENCE par « Ouverture » ; `'formation'` si `$i` est la première étape dont le nom contient le MOT « formation » ; sinon `null`.
  - `sf_raison_guides(array $etat, string $quoi): ?string` — la traduction mot pour mot de `raisonGuides` du CRM (`app/crm/web/src/VueGuides.tsx` l. 466-487, recopiée dans le brief) ; la phrase du théorique pas ouvert devient « Examen théorique pas encore ouvert (Examens théoriques › « Ouvrir l’examen »). » et celle de l'équipe vide « Aucun collaborateur dans l’équipe (Équipes des magasins). ».
  - `sf_blocage(array $dossier, int $i, array $cases, ?array $delai): string` — `''` si rien ; sinon les raisons jointes par une espace : `À cocher : « A », « B ».` · `Délai (N jours|mois) : date de départ inconnue — saisissez-la dans « À cocher ».` · `Délai : validation possible à partir du JJ/MM/AAAA.` · la raison des règles d'étape. Un dossier `arrete` ou `abouti` ⇒ `''`.
  - `sf_dossier_vue(int $id): ?array` — `['dossier'=>{id,candId,nom,email,telephone,lang,ville,oppId,consultant,signeLe,statut,motif,etapeIdx}, 'etapes'=>[{i,nom,couleur,date,qui}], 'courante'=>{i,nom,cases,delai,blocage,qui}|null, 'countdown'=>…projet de cdn_projets() du même nom|null, 'guides'=>gd_etat(nom), 'frise'=>[{date,type:'signature'|'etape'|'point'|'ajd'|'ouverture',titre,sous,etat:'ok'|'cur'|'avenir'|'retard'}], 'fil'=>[]]` (le fil complet vient de Task 4 ; ici `[]`). Frise : signature (`signe_le`), application créée (`countdown.creeLe`), chaque étape (sa date si franchie, sinon la date des points qui la concernent ou rien), points du countdown en retard ou dans les 30 jours, « Aujourd'hui », ouverture (`countdown.ouverture`), triée par date ; une étape sans date garde sa place dans l'ordre des étapes.
  - `sf_dossiers_liste(string $filtre): array` — `$filtre` ∈ `encours` (statut `ouvert`), `ouverts` (`abouti`), `tous` (sans `arrete`) ; rend `['dossiers'=>[{id,nom,ville,signeLe,ouverture,jours,etape:{i,n,nom,couleur},countdown:{id,retard,adater,faits,total}|null,formation:{valides,requis},examen:'reussi'|'ouvert'|'a_ouvrir'|'—',app:{appareils,accesEnvoye},prochaine,statut}], 'kpi'=>{arrives30,retard,formation:{valides,requis},examensAOuvrir,prochaine:{nom,ville,date,jours}|null}, 'compteurs'=>{dossiers,taches,formation,examens,renouvellements}]`. « prochaine » = la raison de blocage de l'étape courante, sinon « Valider « <étape> » », sinon le prochain point du countdown. `examensAOuvrir` = dossiers dont l'étape courante est une étape `examen` et dont l'examen théorique n'est pas ouvert. `compteurs.taches` = points en retard ; `compteurs.renouvellements` = renouvellements dus sous 30 jours (`gd_renouvellements()`).
- Routes (`sf_dossiers_route(string $method, string $reste, array $user): ?array`, branchée dans `sfRoute` avant les routes portées) :
  - `GET /config` → `['actif'=>bool,'migration'=>bool,'qui'=>sf_qui(),'crmUrl'=>sf_crm_url(),'cockpit'=>cockpitUrl de la config,'portailFormation'=>schéma+hôte de la requête . '/formation/']`. Permise éteinte (ajoutée à `sfRoutePermiseEteinte`) ; ne lit aucune table `for_` quand la migration manque.
  - `GET /dossiers?filtre=` → `sf_dossiers_liste`.
  - `GET /dossiers/{id}` → `sf_dossier_vue` ; 404 `{error:'introuvable'}`.

Chaque section de test sème ce dont elle a besoin (les 4 étapes du banc de Task 6 : Montage financier avec deux cases « remis » requises `a` et `b`, Formation, Journée Test & Examen avec délai 7 jours, Ouverture ; le dossier ouvert « Karim Benali » `$idKarim`, un dossier arrêté, un dossier NL `$idNl` ; `$derniere` = index de la dernière étape ; `$appels` = les appels relevés par `$GLOBALS['SF_CRM_FAUX']`) et le retire en fin de section.

- [ ] **Step 1: Write the failing tests** (section « Task 1 — lecture des dossiers » de `tests_suivi_franchise.php`, sur la base de test, en remettant à zéro ce qu'elle crée)

```php
// sf_delai : mois = même jour du mois suivant, ramené au dernier jour
$d = ['signe_le' => '2027-01-31', 'etape_dates' => '{}'];
$v('délai : 1 mois depuis la signature du 31/01 ⇒ 28/02', SuiviFranchise\sf_delai(['delaiMin' => 1, 'delaiUnite' => 'mois', 'delaiDepuis' => -1], $d, 0)['des'] === '2027-02-28');
$v('délai : NULL à l’étape 0 ⇒ depuis la signature', SuiviFranchise\sf_delai(['delaiMin' => 10, 'delaiUnite' => 'jours', 'delaiDepuis' => null], $d, 0)['des'] === '2027-02-10');
$d2 = ['signe_le' => '2027-01-31', 'etape_dates' => '{"0":"2027-03-01 10:00:00"}'];
$v('délai : NULL à l’étape 1 ⇒ depuis l’étape 0', SuiviFranchise\sf_delai(['delaiMin' => 3, 'delaiUnite' => 'jours', 'delaiDepuis' => null], $d2, 1)['des'] === '2027-03-04');
$v('délai : départ inconnu ⇒ des vide', SuiviFranchise\sf_delai(['delaiMin' => 3, 'delaiUnite' => 'jours', 'delaiDepuis' => 0], ['signe_le' => null, 'etape_dates' => '{}'], 1)['des'] === '');
// sf_cases : requise non cochée ⇒ blocage nommé ; cochée à la main ⇒ faite
$dc = ['statut' => 'ouvert', 'jalons_etat' => '{"0":{"b":{"at":"2027-01-02","par":"Pierre B. · Recrutement"}}}', 'signe_le' => '2027-01-01', 'etape_dates' => '{}'];
$cs = SuiviFranchise\sf_cases(['jalons' => [['k' => 'a', 'label' => 'Offre de crédit', 'type' => 'remis', 'requis' => true], ['k' => 'b', 'label' => 'Statuts', 'type' => 'remis', 'requis' => true]]] + $dc, 0, []);
$v('cases : b cochée à la main', $cs[1]['fait'] === true && $cs[1]['par'] === 'Pierre B. · Recrutement');
$v('blocage : la case manquante nommée', SuiviFranchise\sf_blocage($dc, 0, $cs, null) === 'À cocher : « Offre de crédit ».');
$v('blocage : dossier arrêté ⇒ rien', SuiviFranchise\sf_blocage(['statut' => 'arrete'] + $dc, 0, $cs, null) === '');
// case mail auto : l'e-mail parti à la validation de l'étape précédente (etape_idx = i)
$cm = SuiviFranchise\sf_cases(['jalons' => [['k' => 'm', 'label' => 'E-mail', 'type' => 'mail', 'requis' => true]]] + $dc, 1, [['sens' => 'sortant', 'canal' => 'email', 'statut' => 'envoye', 'etape_idx' => 1, 'cree_le' => '2027-02-01 09:00:00', 'tags' => '']]);
$v('case mail : auto et faite', $cm[0]['auto'] === true && $cm[0]['fait'] === true);
// sf_quoi_guides
$et = [['nom' => 'Montage financier'], ['nom' => 'Formation'], ['nom' => 'Journée Test & Examen'], ['nom' => 'Ouverture']];
$v('quoi : formation / examen / ouverture / rien', SuiviFranchise\sf_quoi_guides($et[1], 1, $et) === 'formation' && SuiviFranchise\sf_quoi_guides($et[2], 2, $et) === 'examen'
    && SuiviFranchise\sf_quoi_guides($et[3], 3, $et) === 'ouverture' && SuiviFranchise\sf_quoi_guides($et[0], 0, $et) === null);
// sf_raison_guides : mot pour mot
$etat = ['regles' => ['examen' => true, 'theorique' => true, 'formation' => true, 'ouverture' => true, 'equipe' => true], 'examen' => ['valideLe' => '', 'reussi' => false],
    'theorique' => ['ouvert' => false, 'reussi' => false, 'aRefaire' => [], 'banque' => true], 'formation' => ['requis' => 9, 'valides' => 7, 'manque' => [3, 8]],
    'attestation' => ['complet' => false, 'manque' => []], 'equipe' => ['n' => 0, 'valides' => 0]];
$v('raison formation', SuiviFranchise\sf_raison_guides($etat, 'formation') === 'Blocs de formation d’avant l’ouverture : 7/9 validés (blocs 3, 8 à valider et signer par le formateur).');
$v('raison équipe vide', SuiviFranchise\sf_raison_guides(['regles' => ['ouverture' => false, 'equipe' => true]] + $etat, 'ouverture') === 'Aucun collaborateur dans l’équipe (Équipes des magasins).');
// GET /config : permise éteinte, actif false
SuiviFranchise\setting_put('actif', '0'); http_response_code(200);
$r = sfRoute('GET', '/formation/suivi-franchise/config');
$v('config : éteint ⇒ 200 et actif false', http_response_code() === 200 && $r['actif'] === false && array_key_exists('crmUrl', $r));
$r = sfRoute('GET', '/formation/suivi-franchise/dossiers');
$v('dossiers : éteint ⇒ 409 inactif', http_response_code() === 409 && ($r['error'] ?? '') === 'inactif');
// GET /dossiers et /dossiers/{id} sur deux dossiers semés (un ouvert, un arrêté)
SuiviFranchise\setting_put('actif', '1');
$liste = sfRoute('GET', '/formation/suivi-franchise/dossiers?filtre=encours');
$v('dossiers : l’arrêté n’y est pas', count($liste['dossiers']) === 1 && $liste['dossiers'][0]['nom'] === 'Karim Benali');
$vue = sfRoute('GET', '/formation/suivi-franchise/dossiers/' . $idKarim);
$v('dossier : étape courante et frise', $vue['courante']['i'] === 0 && in_array('ajd', array_column($vue['frise'], 'type'), true));
sfRoute('GET', '/formation/suivi-franchise/dossiers/999999');
$v('dossier : inconnu ⇒ 404', http_response_code() === 404);
```

- [ ] **Step 2: Run them to verify they fail** — Run the suite command (Global Constraints). Expected: FAIL (`sf_delai` undefined).
- [ ] **Step 3: Implement** `etapes.php` (fonctions ci-dessus, `sf_dossiers_route`), la branche dans `routes.php` (`sfCharger` charge `etapes.php`), les colonnes de `for_sf_fil` et le paramètre `$etape` de `sf_fil`. `gd_etat` n'est appelé que pour l'étape courante d'un dossier dont `sf_quoi_guides` n'est pas `null` (pas pour tout le monde à chaque liste : la liste ne lit `gd_etat` que pour ces dossiers-là).
- [ ] **Step 4: Run the suite and the other checks of Global Constraints** — Expected: all PASS.
- [ ] **Step 5: Commit** — `git commit -m "Suivi franchisé : lire les dossiers (cases, délais, règles d'étape, frise)"`

### Task 2: Les gestes sur l'étape — cases, date de départ, étape précédente, arrêter, rouvrir

**Files:**
- Modify: `formation/src/suivi_franchise/etapes.php`
- Test: `formation/bin/tests_suivi_franchise.php`

**Interfaces:**
- Consumes: Task 1 ; `sf_fil()` ; `sf_crm('POST', 'dossier-statut', {cand, statut, motif?, note?, par})` (route du CRM du plan 1).
- Produces (routes ; chaque écriture sous verrou `SELECT … FOR UPDATE` de la ligne du dossier, puis rend `sf_dossier_vue`) :
  - `PUT /dossiers/{id}/cases` {etape:int, k:string, fait:bool, mot?:string, valeur?:string} — pose ou retire `jalons_etat[etape][k]` = `{at: maintenant, par: sf_par(), mot?, valeur?}` ; un `k` absent des jalons de l'étape ⇒ 422 `{error:'case'}` ; une case AUTO ne se retire pas (422 `auto`). Type `resume` : `mot` obligatoire, écrit aussi une note au fil (`tags` `resume:<k>`, `etape` = etape).
  - `PUT /dossiers/{id}/dates` {etape:int, date:'AAAA-MM-JJ'} — corrige la date de validation d'une étape DÉJÀ franchie (`etape < etape_idx`), ou `etape: -1` ⇒ `signe_le` ; date invalide ou future ⇒ 422.
  - `POST /dossiers/{id}/precedente` {vers:int} — `0 ≤ vers < etape_idx` sinon 422 ; retire `etape_dates[j]` pour `j ≥ vers`, GARDE les cases, `etape_idx = vers` ; note au fil « Retour à l'étape N — <nom> » (« Le dossier était à l'étape M · <nom>. Ramené par <sf_par>. », étiquette « Retour d'étape ») ; rien n'est envoyé au franchisé.
  - `POST /dossiers/{id}/arreter` {motif:string (requis), note?:string} — `statut = 'arrete'`, `motif` ; note « Arrêt parcours » au fil ; `sf_crm('POST','dossier-statut', {cand, statut:'arrete', motif, note, par})`. Réponse : la vue + `crm: true|false` (CRM muet = l'arrêt est fait au cockpit, dit).
  - `POST /dossiers/{id}/rouvrir` — `statut = 'ouvert'`, `motif = NULL` ; note « Parcours rouvert » ; CRM `statut: 'ouvert'`.
  - Un dossier `arrete` refuse cases, dates, précédente (409 `arrete`) ; `rouvrir` d'un dossier ouvert ⇒ 409.

- [ ] **Step 1: Write the failing tests**

```php
$u = '/formation/suivi-franchise/dossiers/' . $idKarim;
$GLOBALS['CORPS'] = ['etape' => 0, 'k' => 'a', 'fait' => true]; $r = sfRoute('PUT', "$u/cases");
$v('case : cochée, par la personne vérifiée', $r['courante']['cases'][0]['fait'] === true && str_contains($r['courante']['cases'][0]['par'], '·'));
$GLOBALS['CORPS'] = ['etape' => 0, 'k' => 'zz', 'fait' => true]; sfRoute('PUT', "$u/cases");
$v('case : inconnue ⇒ 422', http_response_code() === 422);
// précédente : dates retirées, cases gardées
SuiviFranchise\db()->exec("UPDATE for_sf_dossiers SET etape_idx = 2, etape_dates = '{\"0\":\"2027-02-01 09:00:00\",\"1\":\"2027-03-01 09:00:00\"}' WHERE id = $idKarim");
$GLOBALS['CORPS'] = ['vers' => 1]; $r = sfRoute('POST', "$u/precedente");
$row = SuiviFranchise\db()->query("SELECT etape_idx, etape_dates, jalons_etat FROM for_sf_dossiers WHERE id = $idKarim")->fetch();
$v('précédente : étape 1, date 1 retirée, date 0 gardée, cases gardées', (int) $row['etape_idx'] === 1 && json_decode($row['etape_dates'], true) === ['0' => '2027-02-01 09:00:00'] && str_contains($row['jalons_etat'], '"a"'));
$v('précédente : une note au fil', (int) SuiviFranchise\db()->query("SELECT COUNT(*) FROM for_sf_fil WHERE dossier_id = $idKarim AND objet LIKE 'Retour à l%'")->fetchColumn() === 1);
// arrêter : CRM prévenu, gestes refusés ensuite
$appels = []; $GLOBALS['SF_CRM_FAUX'] = function ($m, $res, $c) use (&$appels) { $appels[] = [$m, $res, $c]; return ['ok' => true]; };
$GLOBALS['CORPS'] = ['motif' => 'Financement refusé']; $r = sfRoute('POST', "$u/arreter");
$v('arrêter : statut et CRM', $r['dossier']['statut'] === 'arrete' && $appels[0][1] === 'dossier-statut' && $appels[0][2]['statut'] === 'arrete' && $r['crm'] === true);
$GLOBALS['CORPS'] = ['etape' => 0, 'k' => 'a', 'fait' => false]; sfRoute('PUT', "$u/cases");
$v('arrêté : case refusée 409', http_response_code() === 409);
$GLOBALS['CORPS'] = []; $r = sfRoute('POST', "$u/rouvrir");
$v('rouvrir : ouvert, CRM ouvert', $r['dossier']['statut'] === 'ouvert' && end($appels)[2]['statut'] === 'ouvert');
```

- [ ] **Step 2: Run to verify they fail** — Expected: FAIL (route absente ⇒ 404).
- [ ] **Step 3: Implement** the five routes in `sf_dossiers_route`.
- [ ] **Step 4: Run the suite** — Expected: PASS.
- [ ] **Step 5: Commit** — `git commit -m "Suivi franchisé : cases, dates, étape précédente, arrêter, rouvrir"`

### Task 3: « Valider l'étape » — aperçu, e-mail et SMS d'étape, dernière étape

**Files:**
- Modify: `formation/src/suivi_franchise/etapes.php`
- Modify: `formation/src/suivi_franchise/schema.php` (table `for_sf_etape_fichiers`, créée ici ; remplie à Task 5)
- Test: `formation/bin/tests_suivi_franchise.php`

**Interfaces:**
- Consumes: Tasks 1-2 ; `tr_text`, `tr_available`, `smtp_send`, `mail_html_for`, `sf_texte_en_html`, `sms_api_send`, `sf_fil`, `sf_crm`, `cdn_projets()` (lien de l'application, PIN).
- Produces:
  - Table `for_sf_etape_fichiers (id INT AUTO_INCREMENT PK, etape_id INT NOT NULL, nom VARCHAR(200) NOT NULL, mime VARCHAR(100) NOT NULL, lang CHAR(2) NULL, data LONGBLOB NOT NULL, cree_le DATETIME DEFAULT CURRENT_TIMESTAMP, KEY k_etape (etape_id))`.
  - `sf_vars(array $dossier, array $etape, array $vue): array` — `prenom` (premier mot du nom), `nom`, `email`, `zone` et `ville` (`ville`), `etape` (nom de l'étape, traduit), `date` (aujourd'hui, dans la langue), `ouverture` (date d'ouverture du countdown dans la langue, `''` sans), `lien_app` (lien direct de l'application), `pin`, `moi` (premier mot de `sf_qui()['nom']`).
  - `sf_composer(array $dossier, int $vers, bool $ia = true): array` — l'envoi de l'étape `$vers` (celle où le dossier ARRIVE) : `['mail'=>{a,objet,texte,html,lang,traduit:bool,manques:string[],pieces:[{id,nom,lang,repli:bool}]}|null, 'sms'=>{a,texte,lang,traduit:bool,mobile:bool}|null]`. Gabarit traduit AVANT de placer les variables (`tr_text` sur objet, corps, SMS ; `traduit` = la langue du dossier est `fr` ou chaque gabarit a sa version) ; `manques` = les `{variables}` restées vides ou inconnues ; pièces = fichiers de l'étape « toutes langues » + ceux de la langue du dossier, sinon les `fr` (`repli: true`) ; `mail` `null` sans objet ou sans corps à l'étape ou sans e-mail au dossier ; `sms` `null` sans texte ou sans téléphone, `mobile` = numéro mobile (BE / FR / NL / LU, la règle `sms_mobile` du CRM recopiée).
  - `POST /dossiers/{id}/valider` {etape:int, apercu:bool, mail?:bool, sms?:bool, objet?, texte?, smsTexte?} :
    - `etape` ≠ `etape_idx` ⇒ 409 `{error:'etape'}`, rien d'écrit ni d'envoyé ; dossier pas `ouvert` ⇒ 409 ; `sf_blocage` non vide ⇒ 422 `{error:'bloque', raison}`.
    - `apercu: true` ⇒ `{suivante:{i,nom}|null, envoi: sf_composer(…, etape+1)}` ; rien d'écrit.
    - sinon, sous verrou : `etape_dates[etape] = maintenant` ; s'il existe une étape suivante, `etape_idx = etape + 1` et partent (dans cet ordre, chacun seulement s'il est demandé ET possible) l'e-mail (texte retouché `objet`/`texte` s'ils sont fournis, sinon le composé ; jamais si `traduit` est faux et qu'aucun texte retouché n'est fourni) puis le SMS (même règle, mobile seulement) ; chaque envoi au fil (`etape` = etape+1, étiquettes « <nom de l'étape> »), statut réel `envoye`/`echec`. Dernière étape : `statut = 'abouti'`, note « Parcours abouti », `sf_crm('POST','dossier-statut', {cand, statut:'abouti', par})`. Réponse : la vue + `envois:{mail:'envoye'|'echec'|'non'|'non_traduit', sms:…}`, `crm:bool`.

- [ ] **Step 1: Write the failing tests** (une étape semée avec objet / corps FR « Bonjour {prenom}, … {etape} … », SMS FR ; un dossier NL sans traduction ; les envois se comptent par les doublures déjà dans la suite : `Smtp::$envoyes` et `$GLOBALS['SMS']` — ci-dessous `$envois = fn () => count(Smtp::$envoyes) + count($GLOBALS['SMS']) - $base`, `$base` relevé au début de la section)

```php
$u = '/formation/suivi-franchise/dossiers/' . $idKarim;
$GLOBALS['CORPS'] = ['etape' => 0, 'apercu' => true]; $r = sfRoute('POST', "$u/valider");
$v('aperçu : e-mail de l’étape suivante, prénom placé, rien écrit', str_starts_with($r['envoi']['mail']['texte'], 'Bonjour Karim,') && $r['suivante']['i'] === 1
    && (int) SuiviFranchise\db()->query("SELECT etape_idx FROM for_sf_dossiers WHERE id = $idKarim")->fetchColumn() === 0 && $envois() === 0);
$GLOBALS['CORPS'] = ['etape' => 0, 'apercu' => false, 'mail' => true, 'sms' => true]; $r = sfRoute('POST', "$u/valider");
$v('valider : avance, e-mail et SMS partis, au fil', $r['dossier']['etapeIdx'] === 1 && $r['envois']['mail'] === 'envoye' && $r['envois']['sms'] === 'envoye' && $envois() === 2
    && (int) SuiviFranchise\db()->query("SELECT COUNT(*) FROM for_sf_fil WHERE dossier_id = $idKarim AND etape_idx = 1")->fetchColumn() === 2);
$GLOBALS['CORPS'] = ['etape' => 0, 'apercu' => false, 'mail' => true]; sfRoute('POST', "$u/valider");
$v('valider deux fois : 409 etape, rien envoyé de plus', http_response_code() === 409 && $envois() === 2);
// NL sans traduction : aperçu le dit, l'e-mail ne part pas, l'étape avance
$un = '/formation/suivi-franchise/dossiers/' . $idNl;
$GLOBALS['CORPS'] = ['etape' => 0, 'apercu' => true]; $r = sfRoute('POST', "$un/valider");
$v('NL : non traduit', $r['envoi']['mail']['traduit'] === false);
$GLOBALS['CORPS'] = ['etape' => 0, 'apercu' => false, 'mail' => true]; $r = sfRoute('POST', "$un/valider");
$v('NL : étape avancée, e-mail non parti', $r['dossier']['etapeIdx'] === 1 && $r['envois']['mail'] === 'non_traduit' && $envois() === 2);
// bloqué : case requise manquante
$GLOBALS['CORPS'] = ['etape' => 1, 'apercu' => false]; $r = sfRoute('POST', "$u/valider");
$v('bloqué : 422 avec la raison', http_response_code() === 422 && str_starts_with($r['raison'], 'À cocher'));
// dernière étape : abouti + CRM
SuiviFranchise\db()->exec("UPDATE for_sf_dossiers SET etape_idx = $derniere, jalons_etat = '{}' WHERE id = $idKarim");
$GLOBALS['CORPS'] = ['etape' => $derniere, 'apercu' => false]; $r = sfRoute('POST', "$u/valider");
$v('dernière : abouti et CRM prévenu', $r['dossier']['statut'] === 'abouti' && end($appels)[2]['statut'] === 'abouti');
```

- [ ] **Step 2: Run to verify they fail.**
- [ ] **Step 3: Implement** `sf_vars`, `sf_composer`, the route and the table.
- [ ] **Step 4: Run the suite** — Expected: PASS.
- [ ] **Step 5: Commit** — `git commit -m "Suivi franchisé : valider l'étape avec aperçu, e-mail et SMS d'étape"`

### Task 4: Le fil des échanges

**Files:**
- Create: `formation/src/suivi_franchise/fil.php`
- Modify: `formation/src/suivi_franchise/routes.php`, `etapes.php` (`sf_dossier_vue` rend `fil`)
- Test: `formation/bin/tests_suivi_franchise.php`

**Interfaces:**
- Consumes: `sf_crm('GET', 'messages?cand=<candId>&depuis=<signe_le>')` (plan 1 : `{messages:[{id,sens,canal,objet,texte,de,a,statut,smsStatut,le}]}`), `smtp_send`, `sms_api_send`, `sf_fil`.
- Produces:
  - `sf_fil_lire(array $dossier): array` — `['fil'=>[{id,source:'cockpit'|'crm',sens,canal,objet,texte,a,statut,smsStatut,par,le,etape}], 'crmErreur'=>?string]`, le plus récent d'abord ; les lignes du CRM sont celles qu'il rend (le CRM a déjà retiré rebonds et retards) ; les lignes du CRM qui sont la trace d'un envoi du cockpit (étiquette « Suivi franchisé ») ne sont PAS rendues deux fois : le CRM est appelé avec `&sauf=suivi` si sa route l'accepte, sinon le cockpit écarte les lignes du CRM sortantes ; CRM muet ⇒ le fil du cockpit seul + `crmErreur`.
  - `GET /dossiers/{id}/fil` → `sf_fil_lire`.
  - `POST /dossiers/{id}/fil` {canal:'note'|'email'|'sms', objet?, texte (requis)} — note : au fil seulement (et tracée au CRM par `sf_fil`) ; e-mail : `smtp_send` à l'e-mail du dossier (`mail_html_for`, langue du dossier — message LIBRE, jamais traduit d'office), statut réel ; SMS : mobile requis (422 `{error:'mobile'}`), `sms_api_send`, `smsId` transmis à `sf_fil`. Texte vide ⇒ 422. Rend `sf_fil_lire`.

- [ ] **Step 1: Write the failing tests**

```php
$GLOBALS['SF_CRM_FAUX'] = fn ($m, $res, $c) => str_starts_with($res, 'messages')
    ? ['messages' => [['id' => 9, 'sens' => 'entrant', 'canal' => 'email', 'objet' => 'Re: votre étape', 'texte' => 'Merci', 'de' => 'karim@x.be', 'a' => '', 'statut' => '', 'smsStatut' => '', 'le' => '2027-02-02 10:00:00']]]
    : ['ok' => true];
$GLOBALS['CORPS'] = ['canal' => 'note', 'texte' => 'Appel avec la banque']; $r = sfRoute('POST', "$u/fil");
$v('fil : note du cockpit + réponse du CRM, du plus récent', $r['fil'][0]['texte'] === 'Appel avec la banque' && in_array('crm', array_column($r['fil'], 'source'), true));
$GLOBALS['CORPS'] = ['canal' => 'sms', 'texte' => 'Bonjour']; SuiviFranchise\db()->exec("UPDATE for_sf_dossiers SET telephone = '071 12 34 56' WHERE id = $idKarim"); sfRoute('POST', "$u/fil");
$v('fil : SMS vers un fixe refusé', http_response_code() === 422);
$GLOBALS['SF_CRM_FAUX'] = fn () => null; $r = sfRoute('GET', "$u/fil");
$v('fil : CRM muet ⇒ fil du cockpit + erreur dite', $r['crmErreur'] !== null && count($r['fil']) >= 1);
```

- [ ] **Step 2: Run to verify they fail.**
- [ ] **Step 3: Implement** `fil.php` and the two routes.
- [ ] **Step 4: Run the suite** — Expected: PASS.
- [ ] **Step 5: Commit** — `git commit -m "Suivi franchisé : le fil des échanges (cockpit + réponses lues au CRM)"`

### Task 5: Réglages des étapes, annexes d'étape et agenda

**Files:**
- Create: `formation/src/suivi_franchise/reglages.php`
- Modify: `formation/src/suivi_franchise/reprise.php` (`sf_reprise_fichiers`), `routes.php`
- Test: `formation/bin/tests_suivi_franchise.php`

**Interfaces:**
- Produces:
  - `GET /etapes` → `{etapes: sf_etapes() + fichiers:[{id,nom,lang,taille}] par étape, types: [{type,label,auto}]}` (types = ceux du CRM ; `auto` vrai seulement pour `mail` et `resume` dans le cockpit).
  - `PUT /etapes` {etapes:[{id?:int, nom, couleur?, jalons:[{k?,label,type,requis}], delaiMin?, delaiUnite?, delaiDepuis?, owners:string[], mailObjet?, mailCorps?, smsCorps?}]} — la liste COMPLÈTE dans le nouvel ordre ; une étape absente de la liste est supprimée (`actif = 0`, ses fichiers gardés). Validation (422, rien d'écrit) : nom vide, 20 jalons au plus, type inconnu, `delaiDepuis` ≥ son propre index, `delaiUnite` ∉ {jours, mois}. Un jalon sans `k` reçoit une clé neuve stable (`j` + 6 caractères). Puis, dans la même transaction, chaque dossier suit (`sf_remap_dossier(array $map)`, `$map[ancien] = nouveau|null`) : clés de `etape_dates` et `jalons_etat` réécrites (entrées d'une étape supprimée retirées), `etape_idx` = nouvel index de son étape, ou s'il a été supprimé le nouvel index de la première étape suivante qui survit (sinon la dernière) ; `delai_depuis` des étapes réécrit (référence supprimée ⇒ NULL) ; `for_sf_fil.etape_idx` réécrit. Audit `sf_etapes`.
  - `POST /etapes/{id}/fichiers` (multipart `fichier`, `lang` '' | fr | nl | en) — PDF, JPEG, PNG reconnus à la signature, 8 Mo au plus, sinon 422 ; `PUT /etapes/fichiers/{fid}` {lang} ; `DELETE /etapes/fichiers/{fid}` ; `GET /etapes/fichiers/{fid}` sert le fichier (en-têtes : type, `inline`, nom).
  - `sf_reprise_fichiers(bool $ecrire): array` (reprise.php) — copie les `crm_stage_files` des étapes d'après « Signature » (index CRM > index de Signature) vers `for_sf_etape_fichiers` de l'étape reprise correspondante (même correspondance d'index que la reprise des étapes), contenu = `data`, sinon le fichier `file_path` lu dans `getenv('CRM_UPLOADS_DIR') ?: '/var/www/crm/public/uploads/stage-files'` ; absent ⇒ nommé dans le bilan ; idempotente (drapeau `sf.reprise_fichiers_2026_12`) et rafraîchie tant que le module est éteint (Ruling 6 du plan 1) ; appelée par `POST /reprise` après `sf_reprise`, bilan sous `fichiers`.
  - `GET /agenda?mois=AAAA-MM` → `{mois, ouvertures:[{dossierId,nom,ville,date}], points:[{dossierId,nom,date,titre,type,statut,retard}]}` — points des countdowns non archivés de ce mois, sans les « Pas nécessaire » (`na`) ; `mois` invalide ⇒ le mois courant.

- [ ] **Step 1: Write the failing tests**

```php
// remap : supprimer l'étape 0 de [A, B, C] ; un dossier à l'étape 0 passe à B (nouvel index 0), un autre à C garde ses dates rebasées
$ids = array_map('intval', SuiviFranchise\db()->query('SELECT id FROM for_sf_etapes WHERE actif = 1 ORDER BY position, id')->fetchAll(PDO::FETCH_COLUMN));
SuiviFranchise\db()->exec("UPDATE for_sf_dossiers SET etape_idx = 2, etape_dates = '{\"0\":\"2027-01-05 09:00:00\",\"1\":\"2027-02-05 09:00:00\"}', jalons_etat = '{\"1\":{\"a\":{\"at\":\"2027-02-01\"}}}' WHERE id = $idKarim");
SuiviFranchise\db()->exec("UPDATE for_sf_dossiers SET etape_idx = 0, etape_dates = '{}' WHERE id = $idNl");
$GLOBALS['CORPS'] = ['etapes' => array_map(fn ($e) => ['id' => $e['id'], 'nom' => $e['nom'], 'jalons' => $e['jalons'], 'owners' => []], array_slice(SuiviFranchise\sf_etapes(), 1))];
sfRoute('PUT', '/formation/suivi-franchise/etapes');
$k = SuiviFranchise\db()->query("SELECT etape_idx, etape_dates, jalons_etat FROM for_sf_dossiers WHERE id = $idKarim")->fetch();
$v('remap : index et clés suivent', (int) $k['etape_idx'] === 1 && json_decode($k['etape_dates'], true) === ['0' => '2027-02-05 09:00:00'] && array_keys(json_decode($k['jalons_etat'], true)) === ['0']);
$v('remap : dossier sur l’étape supprimée ⇒ la suivante', (int) SuiviFranchise\db()->query("SELECT etape_idx FROM for_sf_dossiers WHERE id = $idNl")->fetchColumn() === 0);
$GLOBALS['CORPS'] = ['etapes' => [['nom' => '', 'jalons' => [], 'owners' => []]]]; sfRoute('PUT', '/formation/suivi-franchise/etapes');
$v('réglages : nom vide ⇒ 422, rien écrit', http_response_code() === 422 && count(SuiviFranchise\sf_etapes()) === 2);
$r = sfRoute('GET', '/formation/suivi-franchise/agenda?mois=2027-02');
$v('agenda : l’ouverture du mois', in_array('Karim Benali', array_column($r['ouvertures'], 'nom'), true));
```

- [ ] **Step 2: Run to verify they fail.**
- [ ] **Step 3: Implement** `reglages.php`, `sf_reprise_fichiers`, the routes.
- [ ] **Step 4: Run the suite + `php formation/bin/sf_port_verifier.php`** — Expected: PASS (`reprise.php` reste le seul lecteur de `crm_`).
- [ ] **Step 5: Commit** — `git commit -m "Suivi franchisé : réglages des étapes, annexes d'étape, agenda"`

### Task 6: La page — noyau, rail, routage, identité, états ; servie à /suivi-franchise/

**Files:**
- Create: `formation/public/suivi-franchise/index.html`, `sf.js`, `sf.css`, `ds.css` (copie de `formation/public/formation/ds.css`), `fonts/` (copie de `formation/public/formation/fonts/`), `img/logo.png`
- Create: `formation/tools/suivi_franchise/banc.php`, `formation/tools/suivi_franchise/captures.cjs`
- Modify: `shared/bin/deploy.sh` (bloc Apache), `shared/public/router.php`, `shared/public/.htaccess`, `formation/CLAUDE.md`

**Interfaces:**
- Consumes: `GET /config`, `GET /qui`, `GET /dossiers` (compteurs du rail), `window.ACCES` de `garde.js`.
- Produces `window.SF` (chaque fichier d'écran l'utilise) :
  - `SF.api(method, chemin, corps?) → Promise<object>` — `fetch(API + chemin, {credentials:'same-origin'})`, JSON ; échec ⇒ `Error` avec `.status` et `.code` (champ `error` de la réponse) ; page HTML au lieu de JSON ⇒ message « Le serveur a renvoyé une page au lieu des données (session expirée ou mauvaise adresse) : rechargez la page. ». `SF.url(chemin)` = l'adresse absolue d'un fichier servi par l'API (PDF, pièce).
  - `SF.esc(s)`, `SF.fD(d)` → `JJ/MM/AAAA`, `SF.fDc(d)` → `JJ/MM`, `SF.jours(d)` → nombre de jours jusqu'à `d` (négatif = passé), `SF.fJ(d)` → « J-12 » / « J » / « J+3 ».
  - `SF.toast(msg, ko=false)` ; `SF.modale({titre, corps, actions:[{txt, a, primaire?, danger?}], large?}) → {el, fermer}` (Échap ferme la modale du dessus seulement) ; `SF.confirmer(texte, {danger?}) → Promise<boolean>`.
  - `SF.entete(kicker, titre, actionsHtml)` ; `SF.vue(nom, fn(params: URLSearchParams))` enregistre un écran ; `SF.aller(hash)` ; `SF.ACT` (gestionnaires `data-a`, remis à zéro à chaque écran ; délégation globale `click` sur `[data-a]`, `change` sur `[data-c]`) ; `SF.CFG` (réponse de `GET /config`) ; `SF.compteurs(c)` met à jour le rail.
  - Écrans (hash, style `#vue?cle=val`) : `dossiers` (défaut), `dossier?id=N`, `taches`, `taches?id=N`, `taches?modele=1`, `agenda?mois=AAAA-MM`, `formation`, `formateurs`, `application?id=N`, `examens`, `renouvellements`, `equipes`, `reglages?onglet=etapes|regles`. Une vue inconnue ⇒ `dossiers`.
- Démarrage de `sf.js` : lit `?de=` dans `location.search` ; appelle `GET /qui` en le relayant (`qui?de=…`) puis retire `de` de l'adresse (`history.replaceState`, le hash gardé) ; 401 `identite` ⇒ écran d'état « Ouvrez le Suivi franchisé depuis le CRM. » + lien « CRM — recrutement ↗ » (`crmUrl` si `GET /config` répond) ; puis `GET /config` : `migration: false` ⇒ « Le Suivi franchisé attend la migration des tables (008). » ; `actif: false` ⇒ « Le Suivi franchisé n'est pas encore en service. » ; sinon rail + écran. Une vue pas encore écrite (tâches suivantes) affiche « Écran à venir. » (retiré à la Task 12).
- Rail (maquette `rail.js`, classes `.sidebar*` de `ds.css`) : logo, kicker « Suivi franchisé », « Retour au cockpit » (`CFG.cockpit`) ; groupes **Ouvertures** (Dossiers en ouverture · Countdown et tâches · Agenda des ouvertures), **Formation** (Candidats en formation · Formateurs · Examens théoriques · Renouvellements), **Après l’ouverture** (Équipes des magasins) ; Réglages ; liens « CRM — recrutement ↗ » (`CFG.crmUrl`) et « Portail Formation ↗ » (`CFG.portailFormation`), `target="_blank" rel="noopener"` ; en bas « nom · fonction » (`CFG.qui`). Compteurs (nombre bordeaux 11 px, sans pastille) : dossiers, taches (en retard), examens (à ouvrir), renouvellements.
- `index.html` : script de repli `/suivi-franchise/` (celui de `commercial/index.html`, chemin remplacé), garde, `ds.css`, `sf.css`, puis `sf.js` et les fichiers d'écran (ajoutés par les tâches suivantes, un `<script>` chacun, dans cet ordre : `ecr-dossiers.js`, `ecr-dossier.js`, `ecr-countdown.js`, `ecr-formation.js`, `ecr-guides.js`, `ecr-reglages.js`).
- `sf.css` : `.toast` / `.toast.ko` et `.modal` / `.modal__box` / `.modal__actions` repris de `commercial/public/commercial/commercial.css` ; lignes à colonnes fixes `.sf-tete` / `.sf-ligne` (flex, gap 12, padding 0 14, ligne ≥ 46 px, en-tête 32 px 10.5 px majuscules) et `.sf-c` (`flex: 0 0 auto`, largeur posée par l'écran) ; ligne choisie `.sf-ligne.is-sel` = fond `rgba(141,29,44,.08)` sans bord ; états `.sf-etat` (carte centrée, texte 13 px). Couleurs = jetons de `ds.css` seulement.
- Apache (`deploy.sh`, à côté du bloc `/commercial/`) : `RedirectMatch 301 ^/suivi-franchise$ /suivi-franchise/` ; `RedirectMatch 301 ^${ALIAS_PATH}/suivi-franchise(/.*)?$ /suivi-franchise$1` ; `AliasMatch ^/suivi-franchise/api/cockpit(/.*)?$ ${TARGET_DIR}/public/api/index.php` ; `Alias /suivi-franchise/assets/ ${TARGET_DIR}/public/assets/` ; `Alias /suivi-franchise/ ${TARGET_DIR}/public/suivi-franchise/` (API, puis assets, puis page) ; recette : `curl` de `/suivi-franchise/` ⇒ 200 (sur le modèle de celle de `/formation/`). `router.php` : `/suivi-franchise/api/cockpit` vers l'API et `/suivi-franchise/assets/` comme `/commercial/assets/`.
- `banc.php` (outil de développement, jamais déployé ailleurs que dans `formation/tools/`) : sur la base locale désignée par `COCKPIT_DB_HOST/NAME/USER/PASSWORD`, crée les tables (migration 008 jouée, `ensureSuiviFranchise()`), sème 4 étapes d'après la signature (Montage financier avec 2 cases « remis » requises, Formation, Journée Test & Examen avec délai 7 jours, Ouverture), 3 dossiers (un à chaque étape, un arrêté), leurs countdowns (points en retard, à dater, faits), un fil, deux formateurs ; pose `sf.actif = '1'` ; imprime l'adresse `http://127.0.0.1:8080/suivi-franchise/?de=<jeton signé>` (`sf_jeton_faire('Pierre B.', 'Recrutement & développement', time() + 600)` de `qui.php`, celui que `sf_qui_verifie` lit). `--vider` retire tout ce qu'il a semé.
- `captures.cjs` : assemble le site (`php shared/bin/assembler_public.php public`), lance `php -S 127.0.0.1:8080 -t public public/router.php`, joue `banc.php`, ouvre l'adresse signée puis chaque hash de la liste `ECRANS` (exportée en tête du fichier, complétée par chaque tâche d'écran) à 1440 × 1000 (`deviceScaleFactor: 1`), échoue (code ≠ 0) au premier `pageerror`, à une requête d'API ≥ 400 non attendue, ou à un écran qui reste sur « Chargement… » plus de 5 s ; écrit les PNG dans `formation/docs/maquettes/suivi-franchise/captures/` ; cas à part : sans `?de=` ni cookie ⇒ l'écran d'identité ; `sf.actif = '0'` ⇒ l'écran « pas encore en service ».

- [ ] **Step 1: Write `banc.php` and `captures.cjs` with `ECRANS = ['#dossiers']`** and run `node formation/tools/suivi_franchise/captures.cjs` — Expected: FAIL (page absente : 404).
- [ ] **Step 2: Implement** the page shell (`index.html`, `sf.js`, `sf.css`, copied `ds.css`, `fonts/`, `img/`), the Apache block, the router and `.htaccess` lines, and a paragraph in `formation/CLAUDE.md` (« Suivi franchisé : page `/suivi-franchise/`, API `/suivi-franchise/api/cockpit/formation/suivi-franchise/…`, `formation/src/suivi_franchise/`, banc et captures »).
- [ ] **Step 3: Run** `node --check formation/public/suivi-franchise/sf.js`, `bash -n shared/bin/deploy.sh`, then `captures.cjs` — Expected: PASS ; relire les trois PNG (rail, écran d'identité, écran « pas en service ») : aucune pilule, aucun gras hors rail actif, aucun texte d'aide.
- [ ] **Step 4: Commit** — `git commit -m "Suivi franchisé : la page /suivi-franchise/ (noyau, rail, identité, états)"`

### Task 7: Dossiers en ouverture et Agenda des ouvertures

**Files:**
- Create: `formation/public/suivi-franchise/ecr-dossiers.js`
- Modify: `index.html` (script), `captures.cjs` (`ECRANS` += `#dossiers?filtre=tous`, `#agenda`)

**Interfaces:**
- Consumes: `GET /dossiers?filtre=`, `GET /agenda?mois=`, `SF.*`.
- Produces: vues `dossiers`, `agenda`.
- **Dossiers** (maquette 01) : kicker « Ouvertures », titre « Dossiers en ouverture » ; barre : recherche (nom, ville ; filtrée dans le navigateur) + `.seg` En cours · Ouverts · Tous avec leurs nombres (filtre dans le hash) ; cinq `.kpi` (Arrivés du CRM — 30 jours · Points en retard · En formation « x/y blocs » · Examens à ouvrir · Prochaine ouverture « J-n · ville · date ») ; une ligne par dossier, colonnes FIXES : Franchisé · lieu 200 (nom, ville dessous) · Signé le 70 · Ouverture 96 (`J-n` en 700 + date ; « à dater ») · Étape 150 (badge « i+1/N » + nom, teinte de la couleur de l'étape) · Countdown 104 (« à jour » vert · « N en retard » danger · « à créer ») · Formation 120 (barre fine + « x/y ») · Examen 96 (« réussi » · « ouvert » · « à ouvrir » or · « — ») · Application 92 (« N appareils » · « PIN pas envoyé » or · « — ») · Prochaine action (flexible). Un clic ouvre `#dossier?id=`. Liste vide : « Aucun dossier. ».
- **Agenda** : mois en titre, « ‹ » « › » (hash), grille du mois (lundi d'abord) ; chaque jour : ouvertures (bordeaux, « Ouverture · ville ») puis points (titre court, danger si en retard) ; un clic sur une ouverture ou un point ouvre le dossier.

- [ ] **Step 1: Add the two hashes to `ECRANS`** and run `captures.cjs` — Expected: FAIL (« Écran à venir. » détecté : `captures.cjs` échoue sur ce texte).
- [ ] **Step 2: Implement** `ecr-dossiers.js`.
- [ ] **Step 3: Run** `node --check` and `captures.cjs` — Expected: PASS ; relire les PNG contre la maquette 01 (colonnes alignées d'une ligne à l'autre).
- [ ] **Step 4: Commit** — `git commit -m "Suivi franchisé : écrans Dossiers en ouverture et Agenda"`

### Task 8: Le dossier d'un franchisé

**Files:**
- Create: `formation/public/suivi-franchise/ecr-dossier.js`
- Modify: `index.html`, `captures.cjs` (`ECRANS` += `#dossier?id=<premier dossier du banc>` et l'aperçu ouvert : `#dossier?id=…&valider=1`)

**Interfaces:**
- Consumes: `GET /dossiers/{id}`, `PUT …/cases`, `PUT …/dates`, `POST …/precedente|arreter|rouvrir|valider`, `GET|POST …/fil`, `GET /formation/suivi` (blocs du dossier), `POST /countdown/projets/{id}/acces`, `GET /countdown/projets/{id}` (PIN, lien, appareils), `POST /formation/envoyer`.
- Produces: vue `dossier` (maquette 02). En-tête : kicker « Dossiers en ouverture › ville », titre « nom · L’Atelier By ville », étiquettes « Contrat signé le JJ/MM » et « Ouverture J-n · JJ/MM », actions : « Appeler » (`tel:`), « Écrire » (ouvre la saisie du fil), « Fiche au CRM ↗ » (`CFG.crmUrl` + `#candidat=<email>`). Grille `330px minmax(0,1fr) 330px` (empilée sous 1280 px) :
  - gauche « Le dossier, date par date » = la `frise` rendue (date 42 px alignée à droite, rond 22 px vert fait / bordeaux en cours / gris à venir, ligne « Aujourd’hui ») ; liseré de phase = un filet 1 px vert en tête des étapes de la phase, jamais une bande ;
  - centre, carte de l'étape : « Parcours · étape i+1 sur N · qui », nom de l'étape ; pour une étape « formation » la grille des blocs (fait / à valider / neutre) ; « À cocher » (case, libellé, « requis » / « auto » en colonnes fixes ; `montant` = date + montant ; `presence` = Présent / Annulé ; `resume` = zone de texte ; ✕ pour décocher une case manuelle) ; délai (jauge « dès le JJ/MM/AAAA », « ✎ Corriger la date de départ » → `PUT dates`) ; pied : « ↩ Étape précédente » (choix de l'étape, confirmation qui dit quelles étapes redeviennent à faire et que rien n'est envoyé), la raison du blocage en `--stop`, « Valider l’étape » (primaire, grisé avec `title` = raison), « Arrêter » ; dossier arrêté : « Rouvrir le parcours ». « Valider l’étape » ouvre l'aperçu (`valider` `apercu:true`) : e-mail (destinataire, objet, rendu, pièces, « ⚠ pas de version <langue> : l'e-mail ne partira pas » quand non traduit, `manques` nommés, « ✎ Modifier » pour retoucher objet et texte), SMS (texte, « numéro fixe » / « sans numéro »), cases « Envoyer l'e-mail » / « Envoyer le SMS » cochées quand possible ; boutons « Valider sans envoi » et « Valider et envoyer » ; un 409 `etape` ⇒ toast « Le dossier a changé entre-temps » et rechargement.
  - centre, carte « Échanges avec le franchisé » : le fil (bulle sortante à droite, entrante à gauche ; canal · date · statut / accusé SMS ; « ⚠ E-mail non parti » sur un échec), `crmErreur` dit en ambre ; saisie E-mail (objet + texte) / SMS (compteur de caractères, `coutSms` du CRM recopiée : GSM-7 160, sinon 70) / Note.
  - droite : « Application du franchisé » (QR du lien direct dessiné dans le navigateur — `qrcode-generator` recopié dans `formation/public/suivi-franchise/vendor/qrcode.js`, licence MIT gardée —, PIN en 700 15 px, appareils, « Copier le lien », « Renvoyer l’accès » → `POST /countdown/projets/{id}/acces`, « Régler l’application › » → `#application?id=`) ; « Countdown » (5 prochains points : date, J-n, titre, responsable ; en retard en danger ; « Ouvrir le countdown › ») ; « Formateurs de ce dossier » (bloc · nom · « lien envoyé le … » · « ✉ » → `POST /formation/envoyer`).

- [ ] **Step 1: Add the hashes to `ECRANS`**, run `captures.cjs` — Expected: FAIL.
- [ ] **Step 2: Implement** `ecr-dossier.js` and `vendor/qrcode.js`.
- [ ] **Step 3: Run** `node --check`, `captures.cjs` — Expected: PASS. Puis, à la main sur le banc : cocher une case requise, valider avec envoi (doublures du banc : `smtp`/`sms` non configurés ⇒ « échec » dit au fil, rien ne part), revenir d'une étape, arrêter et rouvrir ; relire les PNG contre la maquette 02.
- [ ] **Step 4: Commit** — `git commit -m "Suivi franchisé : écran du dossier (frise, étape, valider, fil, application)"`

### Task 9: Countdown et tâches

**Files:**
- Create: `formation/public/suivi-franchise/ecr-countdown.js`
- Modify: `index.html`, `captures.cjs` (`ECRANS` += `#taches`, `#taches?id=<un countdown du banc>`, `#taches?modele=1`)

**Interfaces:**
- Consumes: les routes `/countdown*` du plan 1 (relevé § 6.2).
- Produces: vue `taches` = `VueCountdown.tsx` du CRM (`app/crm/web/src/VueCountdown.tsx`, à lire en entier) réécrit sans changer ce qu'il fait : liste des dossiers (J-n, avancement, en retard), « Modèle par défaut » ; l'éditeur d'un countdown (ouverture, avancement, en retard, à dater, prochain point ; puces Tous · À venir · En retard · À dater · Faits ; « Ranger par Ligne · Date » ; colonnes FIXES N° 40 · point · type 112 · date 140 · J- 52 · responsable 150 · statut 92 · annexes 40 ; glisser pour réordonner dans une ligne ; détail d'un point : description, note, sous-tâches, liens, annexes — dépôt `POST /countdown/pieces` —, journal ; « ↺ » remet la date du modèle ; PIN, « ↻ Nouveau PIN » avec confirmation, appareils « Déconnecter », « Envoyer l'accès ») ; le modèle (« J- » au lieu des dates, mêmes colonnes). Plus la vue « Countdown et tâches » des Candidats franchisés du CRM (`VueFranchises.tsx`, partie countdown) : en tête de la liste, les tâches à faire en retard puis des 14 prochains jours, à cocher d'ici (`PUT /countdown/points/{id}` statut fait). Les libellés « Paramètres › Countdown » du CRM deviennent « Countdown et tâches ».

- [ ] **Step 1: Add the hashes, run `captures.cjs`** — Expected: FAIL.
- [ ] **Step 2: Implement** `ecr-countdown.js`.
- [ ] **Step 3: Run** `node --check`, `captures.cjs` — Expected: PASS ; à la main : cocher une tâche, changer une date (« date manuelle » puis « ↺ »), déposer une annexe, nouveau PIN.
- [ ] **Step 4: Commit** — `git commit -m "Suivi franchisé : Countdown et tâches"`

### Task 10: Candidats en formation, Formateurs, Régler l'application

**Files:**
- Create: `formation/public/suivi-franchise/ecr-formation.js`
- Modify: `index.html`, `captures.cjs` (`ECRANS` += `#formation`, `#formateurs`, `#application?id=<dossier du banc>`)

**Interfaces:**
- Consumes: `GET /formation/suivi`, `PUT /formation/formateur`, `POST /formation/envoyer|nouveau-lien|rouvrir`, `GET /formation/rapport|attestation?prospect=` (`SF.url`), `GET /countdown/projets/{id}`, `PUT /countdown/projets/{id}`, `PUT /countdown/points/{id}`, `GET /countdown/apercu-acces`, `POST /countdown/projets/{id}/acces`, `GET /equipe`.
- Produces:
  - vue `formation` = `VueAppMobile.tsx` du CRM (à lire en entier) : par candidat, lien et QR de son application, « Rétro-planning & agenda » (lien direct, PIN, ouverture), avancement « n/11 », « Rapport PDF », « Attestation » (grisée avec ce qui manque en `title`) ; déplié, par bloc : formateur (liste des formateurs connus), e-mail, lien et QR, validation (« ✓ date · acquis/total », « Rouvrir »). « Ajouter un candidat… » n'existe plus (spec : le cockpit ne reçoit que des dossiers signés).
  - vue `formateurs` : un formateur par ligne (nom, e-mail, ses blocs et candidats, lien + QR, « ✉ », « ↻ Nouveau lien »).
  - vue `application?id=` = `AssistantApplication.tsx` du CRM (à lire en entier) en mode MODIFIER (le countdown existe déjà) : mêmes quatre étapes (1 · le dossier : nom affiché, langue, e-mail, mobile ; 2 · l'ouverture, consultant référent — liste = `GET /equipe` —, contact affiché, les points ✓ / ✗ / qui / note ; 3 · les formateurs par bloc ; 4 · l'accès : PIN, lien, QR, « ⬇ QR code (PNG) », « 🖨 Fiche d'accès A4 », e-mail et SMS tels qu'ils partiront) ; « Enregistrer et envoyer l'accès » (action principale) · « Enregistrer sans envoyer ». Ce qui change s'écrit par `PUT /countdown/projets/{id}` et `PUT /countdown/points/{id}` (statut `done` / `na`, `resp`, `respNom`, note) ; rien n'est écrit avant le bouton ; l'écran final dit ce qui est fait.

- [ ] **Step 1: Add the hashes, run `captures.cjs`** — Expected: FAIL.
- [ ] **Step 2: Implement** `ecr-formation.js`.
- [ ] **Step 3: Run** `node --check`, `captures.cjs` — Expected: PASS ; à la main : désigner un formateur, régler l'application (un point ✗, un point ✓ avec note) et enregistrer sans envoyer, puis vérifier dans `#taches?id=` que le point ✗ est « Pas nécessaire ».
- [ ] **Step 4: Commit** — `git commit -m "Suivi franchisé : formation, formateurs, régler l'application"`

### Task 11: Examens théoriques, Renouvellements, Équipes des magasins

**Files:**
- Create: `formation/public/suivi-franchise/ecr-guides.js`
- Modify: `index.html`, `captures.cjs` (`ECRANS` += `#examens`, `#renouvellements`, `#equipes`)

**Interfaces:**
- Consumes: `GET /guides`, `GET /guides/etat?prospect=`, `POST /examens/ouvrir`, `POST /examens/essai`, `GET /examens/dossier?prospect=`, `POST /guides/recyclage`, `POST /guides/equipe`, `PUT|DELETE /guides/equipe/{id}`.
- Produces (onglets « Par dossier » et « Examen et renouvellements » de `VueGuides.tsx` du CRM, à lire en entier, répartis en trois écrans ; le pack de signature reste au CRM et n'apparaît pas) :
  - vue `examens` : un dossier par ligne (étape, bloc 10 « mise en route · examen » validé / réussi, examen théorique en colonne FIXE de 190 px : « Ouvrir l’examen », essais, « ✓ réussi le … », « ＋ 1 essai » après deux échecs ; les passages d'un dossier dépliés : mode, essai, thème, résultat).
  - vue `renouvellements` : la liste de `renouvellements` (candidat, compétence, bloc, dernière validation, échéance, jours restants en colonne fixe, formateur) ; « ✓ Renouvelée » (`POST /guides/recyclage`, date, réussi, commentaire).
  - vue `equipes` : par dossier, ses collaborateurs (nom, profil, plan validé le / par) ; « ＋ Collaborateur », « ✓ Plan validé », « ✕ ».

- [ ] **Step 1: Add the hashes, run `captures.cjs`** — Expected: FAIL.
- [ ] **Step 2: Implement** `ecr-guides.js`.
- [ ] **Step 3: Run** `node --check`, `captures.cjs` — Expected: PASS ; à la main : ouvrir l'examen d'un dossier, ajouter un collaborateur et valider son plan.
- [ ] **Step 4: Commit** — `git commit -m "Suivi franchisé : examens, renouvellements, équipes"`

### Task 12: Réglages, et la relecture de toute la page

**Files:**
- Create: `formation/public/suivi-franchise/ecr-reglages.js`
- Modify: `index.html`, `sf.js` (retrait de « Écran à venir. »), `captures.cjs` (`ECRANS` += `#reglages?onglet=etapes`, `#reglages?onglet=regles`)

**Interfaces:**
- Consumes: `GET|PUT /etapes`, `POST /etapes/{id}/fichiers`, `PUT|DELETE|GET /etapes/fichiers/{fid}`, `GET /guides` (`regles`), `PUT /guides/regles`, `POST /reprise`.
- Produces: vue `reglages` :
  - onglet « Étapes après la signature » : la liste des étapes (glisser pour réordonner, « ＋ Étape », ✕ avec confirmation qui nomme les dossiers posés sur elle — ils passent à la suivante) ; une étape dépliée : nom, couleur de phase, « Qui s'en occupe » (badges de `GET /equipe`), « À cocher » (libellé, type, requise, ordre ; 20 au plus), délai minimum (nombre, jours / mois, « Compté depuis » : la signature du contrat ou une étape précédente), envois (objet, e-mail, SMS avec compteur ; variables proposées `{prenom} {nom} {ville} {etape} {date} {ouverture} {lien_app} {pin} {moi}`), annexes (dépôt, langue « Toutes / FR / NL / EN » en colonne fixe de 150 px, 👁, ✕ ; « ⚠ pas de version NL » quand des annexes sont réservées sans version NL). Rien n'est écrit avant « Enregistrer les étapes » (un seul `PUT /etapes`) ; 422 ⇒ la raison sur le champ.
  - onglet « Règles d'étape » : les interrupteurs de `regles` (formation, examen, théorique, ouverture, équipe), libellés repris du CRM, enregistrés au clic ; et « Reprendre du CRM » (administrateur du siège : `POST /reprise` simulation puis écriture, bilan affiché), visible seulement quand `CFG.actif` est vrai et que la reprise n'est pas faite — sinon absent.
  - Le modèle du countdown n'est PAS ici : le rail « Countdown et tâches » le porte (`#taches?modele=1`) ; un lien « Modèle du countdown › » y mène.
- Relecture finale de la page entière (dans cette tâche) : `captures.cjs` sur tous les `ECRANS` + les deux états ; contrôle visuel de chaque PNG contre la checklist du design system (§ 12 de `docs/DESIGN_SYSTEM.md`) et les Global Constraints ; corriger ce qui dépasse.

- [ ] **Step 1: Add the hashes, run `captures.cjs`** — Expected: FAIL.
- [ ] **Step 2: Implement** `ecr-reglages.js` ; retirer « Écran à venir. » de `sf.js`.
- [ ] **Step 3: Run** every check of Global Constraints, `node --check` on every `formation/public/suivi-franchise/*.js`, and `captures.cjs` — Expected: all PASS ; relire chaque PNG.
- [ ] **Step 4: Commit** — `git commit -m "Suivi franchisé : réglages des étapes et règles, relecture de la page"`

### Task 13: Le cockpit « Formation des candidats » (/formation-candidats/) — à faire AVANT la Task 12

Décision du propriétaire (12/12/2026, en cours de plan) : « faire encore un dossier cockpit en plus qui serait la formation des candidats », « page à part, lien du portail », « pour ne pas le mélanger avec la formation », « formation sans les équipes ». La formation des candidats franchisés quitte le rail du Suivi franchisé et devient une page à part, à côté de lui, qui n'est pas le Portail de formation (`/formation/`).

**Files:**
- Create: `formation/public/formation-candidats/index.html` (+ `img/logo.png` s'il le faut ; les feuilles, le noyau et les écrans sont ceux de `formation/public/suivi-franchise/`, chargés en `../suivi-franchise/…`)
- Modify: `formation/public/suivi-franchise/sf.js` (page configurable), `index.html` (sa configuration), les écrans qui pointent vers l'autre page, `shared/bin/deploy.sh`, `shared/public/router.php`, `shared/public/.htaccess`, `formation/tools/suivi_franchise/captures.cjs`, `formation/CLAUDE.md`

**Interfaces:**
- Chaque page déclare, AVANT `sf.js`, `window.SF_PAGE = {cle, kicker, titre, defaut, groupes:[{titre, ecrans:[vue…]}], liens:[{libelle, href, externe}], compteurs:[…]}` ; `sf.js` en tire son rail, sa liste d'écrans (une vue enregistrée par un fichier mais absente de la page n'est pas atteignable : vue inconnue ⇒ l'écran par défaut de la page), son titre de document et ses compteurs. Rien d'autre ne change dans le noyau (API, identité, états, garde).
- **Suivi franchisé** (`/suivi-franchise/`) : Ouvertures (Dossiers en ouverture · Countdown et tâches · Agenda des ouvertures) · Après l’ouverture (Équipes des magasins) · Réglages ; liens : « Formation des candidats » (`../formation-candidats/`, même onglet), « CRM — recrutement ↗ », « Portail Formation ↗ ». « Régler l’application » (`#application?id=`) reste ici (c'est l'application du franchisé et son countdown). Compteurs : dossiers, taches.
- **Formation des candidats** (`/formation-candidats/`, kicker « Formation des candidats ») : Formation (Candidats en formation · Formateurs · Examens théoriques · Renouvellements) ; liens : « Suivi franchisé » (`../suivi-franchise/`, même onglet), « CRM — recrutement ↗ », « Portail Formation ↗ ». Défaut : Candidats en formation. Compteurs : examens, renouvellements.
- Liens d'une page vers un écran de l'autre : `../formation-candidats/#formateurs`, `../suivi-franchise/#dossier?id=N`, `../suivi-franchise/#application?id=N` (une aide du noyau `SF.lien(vue, params)` qui sait sur quelle page vit chaque vue, pour ne jamais écrire le chemin à la main dans un écran).
- Même API (`api/cockpit/formation/suivi-franchise`, alias `/formation-candidats/api/cockpit` comme celui du Suivi franchisé), même identité (cookie `sf_qui`, chemin `/` : on passe d'une page à l'autre sans `?de=`), mêmes écrans d'état.
- Apache (`deploy.sh`, à côté du bloc `/suivi-franchise/`, même forme : redirections, API, assets, page) ; recette `curl` de `/formation-candidats/` ⇒ 200 ; `router.php` et `.htaccess` comme pour `/suivi-franchise/`.

- [ ] **Step 1: Étendre `captures.cjs`** aux deux pages (liste `{page, hashes}`) : `/formation-candidats/` avec `#formation`, `#formateurs`, `#examens`, `#examens?voir=…`, `#renouvellements` ; `/suivi-franchise/` garde les siens sans eux ; un fichier partagé chargé en 404 sous l'une des deux pages, ou un lien vers l'autre page qui mène à « Écran à venir. » / à l'écran par défaut, fait échouer. Ouvrir la seconde page SANS `?de=` après la première (cookie) doit marcher. Lancer — Expected: FAIL (page absente).
- [ ] **Step 2: Implement** `SF_PAGE`, `SF.lien`, les deux configurations, la page, les liens croisés, Apache / routeur / `.htaccess`, CLAUDE.md.
- [ ] **Step 3: Run** `node --check`, `bash -n shared/bin/deploy.sh`, les contrôles PHP, `captures.cjs` — Expected: PASS ; regarder les PNG des deux rails.
- [ ] **Step 4: Commit** — `git commit -m "Suivi franchisé : le cockpit Formation des candidats, page à part"`
