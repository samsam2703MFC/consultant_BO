# L'assistant de la semaine : le chiffre N-1 et la fourchette de budget — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Dans l'assistant de la semaine, le CA de chaque jour devient le même jour N-1 × le coefficient des 8 dernières semaines, l'étape 1 montre le tableau de la variante A (heures, fourchette de budget, CA, grosses commandes N-1) et les propositions coupent d'abord dans les temps morts.

**Architecture:** Une lecture serveur à part, `GET /dashboard/equipe/semaine/chiffre` (nouveau module `panel/src/equipe_chiffre.php`, fonctions pures `eqc*` testées sans réseau + une fonction d'E/S), sous l'option « assistant ». L'écran (`panel/public/dashboard/equipe.js`) la lit à l'ouverture de l'assistant ; s'il l'a, il passe aux calculs existants (`asBilan`, `asPropositions`, `asTrois`, `asQuatre`) une copie du planning dont l'objectif des jours est remplacé.

**Tech Stack:** PHP 8.1 sans framework (tests : scripts `php panel/bin/tests_*.php` à doublures), JavaScript vanilla, Playwright pour la vérification à l'écran (fausse API `panel/tools/videos/mock.js`).

**Spec:** `docs/superpowers/specs/2026-11-29-assistant-chiffre-n1-design.md` ; maquettes `panel/docs/maquettes/assistant-chiffre-n1/` (`apres.png` = la cible).

## Global Constraints

- Code, commentaires, interface et commits en français ; commits atomiques ; pas d'URL, clé ni identifiant en dur.
- Préfixe des fonctions globales du nouveau module : `eqc` (`php shared/bin/tests_noms_globaux.php` doit passer).
- Le CA : comptoir + B2B, TTC (margin-heatmap du panel, la copie de caisse à défaut), le même jour = 364 jours plus tôt.
- Coefficient : 8 dernières semaines complètes (finies avant la semaine d'aujourd'hui) ; une semaine compte si son CA et son N-1 sont > 0 et que leurs jours vendus diffèrent d'un au plus ; moins de 4 semaines comptées → 1,00 et motif « moins de 4 semaines comparables ».
- Fourchette : `P.budget.cible` → `P.budget.rouge` (jamais 17 / 20 en dur) × CA ÷ coût moyen de l'équipe (le `moy` d'`asBilan`).
- Grosse commande : un ticket ≥ `EQP_GROSSE_CDE` = 250 € TTC ; montrée, jamais retirée du CA.
- Aucun badge dans le tableau de l'étape 1 : seule la couleur du texte (vert `--green` dans la fourchette, rouge `--stop` au-dessus).
- La lecture qui échoue ne bloque rien : l'assistant marche comme avant (budget du mois).
- Toute route nouvelle : `python3 panel/tools/dashboard-api-index.py` puis l'index commis.

## Review Focus

- Un magasin sans N-1 (Halle, ouvert en février 2026) : chaque jour retombe sur le budget du mois, le pied le dit, pas de « 0 € » → test `eqcJours` + vérification à l'écran (Tâche 3).
- Un jour N-1 fermé ou sans vente dans une semaine qui en a (un jour férié) : ce jour prend le budget du mois, les autres le N-1 → test `eqcJours` (Tâche 1).
- Une semaine en cours (aujourd'hui dedans) : les jours passés gardent leur CA réel de caisse (`J.ca`), seuls les jours à venir prennent le N-1 → règle de `asPlanning` (Tâche 3).
- La lecture `semaine/chiffre` refusée (option éteinte, 403) ou en erreur : l'assistant s'ouvre quand même, sans tableau N-1 → vérification à l'écran (Tâche 3).
- Un ticket du même client en plusieurs lignes de caisse : la commande se compte par ticket (`ticket_key`), pas par ligne → test `eqcCommandes` (Tâche 1).

---

### Task 1: Le calcul (pur) — coefficient, commandes, jours

**Files:**
- Create: `panel/src/equipe_chiffre.php`
- Create: `panel/bin/tests_equipe_chiffre.php`

**Interfaces:**
- Produces:
  - `const EQP_GROSSE_CDE = 250.0;` `const EQC_SEMAINES = 8;` `const EQC_SEMAINES_MIN = 4;`
  - `eqcCoef(array $semaines): array` — `$semaines` : liste de `['ca' => ?float, 'jours' => int, 'caN1' => ?float, 'joursN1' => int]` ; rend `['valeur' => float (2 déc.), 'semaines' => int, 'ca' => float, 'caN1' => float, 'motif' => ?string]`.
  - `eqcCommandes(array $lignes, float $seuil): array` — `$lignes` : lignes SQL `['ticket' => string, 'ts' => 'Y-m-d H:i:s', 'ttc' => float|string, 'societe' => ?string, 'b2b' => int]` ; rend `['Y-m-d' => [['heure' => 'HH:MM', 'montant' => float, 'client' => ?string, 'b2b' => bool], …]]`, par jour, triées par heure ; un ticket en plusieurs lignes : ses montants additionnés, puis le seuil.
  - `eqcJours(array $dates, array $caN1, array $commandes, array $creux): array` — `$dates` : les 7 jours de la semaine ; `$caN1` : `['Y-m-d (N-1)' => ['ca' => float, 'source' => 'panel'|'caisse']]` ; rend la liste `[['date', 'dateN1', 'caN1' => ?float, 'source' => ?string, 'commandes' => list, 'creux' => ?list], …]`.

- [ ] **Step 1: Écrire les tests** (`panel/bin/tests_equipe_chiffre.php`, même harnais que `tests_equipe.php` : `verifie(nom, cond)`, sortie 0/1, `require __DIR__ . '/../src/equipe_chiffre.php'`)

```php
$c = eqcCoef([['ca'=>1060,'jours'=>6,'caN1'=>1000,'joursN1'=>6], …8 semaines identiques…]);
verifie('coef : 8 semaines à +6 % → 1,06', $c['valeur'] === 1.06 && $c['semaines'] === 8 && $c['motif'] === null);
$c = eqcCoef([['ca'=>1200,'jours'=>6,'caN1'=>300,'joursN1'=>2], ['ca'=>1000,'jours'=>6,'caN1'=>null,'joursN1'=>0], …3 semaines à 1100/1000…]);
verifie('coef : semaines sans N-1 ou incomplètes écartées ; 3 restantes → 1,00 et motif', $c['valeur'] === 1.0 && $c['semaines'] === 3 && $c['motif'] === 'moins de 4 semaines comparables');
$k = eqcCommandes([['ticket'=>'A','ts'=>'2025-12-04 09:12:00','ttc'=>'300.00','societe'=>'Brasserie du Centre','b2b'=>1],
                   ['ticket'=>'A','ts'=>'2025-12-04 09:12:00','ttc'=>'120.00','societe'=>'Brasserie du Centre','b2b'=>1],
                   ['ticket'=>'B','ts'=>'2025-12-04 11:00:00','ttc'=>'249.99','societe'=>null,'b2b'=>0]], 250.0);
verifie('commandes : un ticket en deux lignes additionné (420 €), sous le seuil écarté',
    count($k['2025-12-04']) === 1 && $k['2025-12-04'][0] === ['heure'=>'09:12','montant'=>420.0,'client'=>'Brasserie du Centre','b2b'=>true]);
$J = eqcJours(['2026-11-30', …, '2026-12-06'], ['2025-12-01'=>['ca'=>1520.0,'source'=>'panel']], ['2025-12-01'=>[…]], ['2026-11-30'=>[[840,900]]]);
verifie('jours : le N-1 à 364 jours, un jour N-1 sans vente reste null',
    $J[0]['dateN1'] === '2025-12-01' && $J[0]['caN1'] === 1520.0 && $J[1]['caN1'] === null && $J[1]['source'] === null && $J[0]['creux'] === [[840,900]] && $J[1]['creux'] === null);
```

- [ ] **Step 2:** `php panel/bin/tests_equipe_chiffre.php` → échoue (fichier `equipe_chiffre.php` absent).
- [ ] **Step 3:** Écrire les trois fonctions et les constantes dans `panel/src/equipe_chiffre.php` (en-tête de module comme `equipe_absences.php` : ce qu'il fait, la demande de Sam du 29/11/2026, la spec).
- [ ] **Step 4:** `php panel/bin/tests_equipe_chiffre.php` → tout passe ; `php shared/bin/tests_noms_globaux.php` → 0.
- [ ] **Step 5: Commit** — `git add panel/src/equipe_chiffre.php panel/bin/tests_equipe_chiffre.php && git commit -m "Mon équipe : le calcul du chiffre N-1 de l'assistant (coefficient, grosses commandes, jours)"`

### Task 2: La route `GET /dashboard/equipe/semaine/chiffre`

**Files:**
- Modify: `panel/src/equipe_chiffre.php` (l'E/S et la route)
- Modify: `panel/src/equipe.php` (`eqpOptionsRoute`, `eqpRoute`, `ep_equipe_taches` → `eqpCreuxSemaine`)
- Modify: `shared/public/api/index.php:186` (le `require` après `equipe.php`)
- Modify: `panel/bin/tests_equipe_chiffre.php`
- Regenerate: `panel/public/dashboard/api-index.json`

**Interfaces:**
- Consumes: Tâche 1 ; `vsPeriodes`, `vsLireMagasin`, `vsMagasin` (`shared/src/ventes_semaines.php`) ; `eqpTempsMorts` ; `eqpShop`, `eqpErreur`.
- Produces:
  - `eqpCreuxSemaine(int $shop, array $jours): array` dans `equipe.php` — `['Y-m-d' => ?list]`, la boucle actuelle d'`ep_equipe_taches` (qui l'appelle désormais ; `joursLus` = le nombre de non-null).
  - `eqcDonnees(int $shop, string $du, string $auj): array` — la réponse : `['shop', 'du', 'jours' => eqcJours(…), 'coef' => eqcCoef(…), 'n1Motif' => ?string, 'seuilCommande' => EQP_GROSSE_CDE]`.
  - `ep_equipe_chiffre(): array` (valide `du` : AAAA-MM-JJ, un lundi, à un an au plus ; sinon 422) et `eqcRoute(string $method, string $path): ?array`, branchée dans `eqpRoute` à côté de `eqfRoute`/`eqaRoute`.
  - `eqpOptionsRoute` : `'/dashboard/equipe/semaine/chiffre' => ['assistant']`.
- Le N-1 de la semaine se lit avec les 8 semaines du coefficient en un seul `vsLireMagasin` : les périodes de `vsPeriodes('semaine', <dimanche de la semaine d'avant aujourd'hui>, EQC_SEMAINES)` plus une pseudo-période `['du'=>N1lundi,'jusqua'=>N1dimanche,'du1'=>N1lundi,'au1'=>N1dimanche,'futur'=>false]`. Par jour N-1 : le panel s'il l'a, sinon la caisse. `n1Motif` : celui de `vsMagasin` si aucun jour N-1 n'a de CA.
- Les commandes : `SELECT /*+ MAX_EXECUTION_TIME(8000) */ t.ticket_key ticket, t.insert_timestamp ts, t.total_gross_amount_after_discount ttc, k.company_name societe, COALESCE(k.is_b2b,0) b2b FROM \`transaction\` t LEFT JOIN client k ON k.id = t.id_client WHERE t.id_shop = ? AND t.insert_timestamp >= ? AND t.insert_timestamp < ? AND t.ticket_key IN (…tickets du jour ≥ seuil…)` — écrite en une requête avec un `GROUP BY t.ticket_key HAVING SUM(ttc) >= ?` en sous-requête ; base muette → aucune commande (pas d'erreur).
- Gardée une heure : `setting('eqcChiffre:{shop}:{du}')` `{le: time(), r: …}` écrit dans `ceo_app_setting` comme `resJoursPanel`.

- [ ] **Step 1: Tests de la route** (doublures dans le test : `vsPeriodes`/`vsLireMagasin`/`vsMagasin` rendant des jours fixes, `eqpTempsMorts` → creux fixes, `Db::rows` → lignes de commandes) :
  - `verifie('route : 422 si du n’est pas un lundi', …)` avec `$_GET = ['shop'=>'4','du'=>'2026-12-01']`.
  - `verifie('route : 7 jours, N-1 à 364 jours, coef 1,06, commandes du jeudi', …)` avec `du=2026-11-30`.
  - `verifie('route : sans N-1 nulle part, n1Motif rendu et caN1 null partout', …)`.
  - `verifie('option assistant éteinte : 403 motif option', …)` en passant par `eqpRoute('GET', '/dashboard/equipe/semaine/chiffre')` avec `Db::$options = '{"assistant":false}'`.
- [ ] **Step 2:** `php panel/bin/tests_equipe_chiffre.php` → les quatre nouveaux échouent.
- [ ] **Step 3:** Implémenter `eqpCreuxSemaine`, `eqcDonnees`, `ep_equipe_chiffre`, `eqcRoute`, le branchement et le `require`.
- [ ] **Step 4:** `php panel/bin/tests_equipe_chiffre.php`, `php panel/bin/tests_equipe.php`, `php shared/bin/tests_noms_globaux.php`, `php shared/bin/test_chargement.php` → tout passe ; `python3 panel/tools/dashboard-api-index.py` → l'index contient `semaine/chiffre`.
- [ ] **Step 5: Commit** — `git commit -m "Mon équipe : GET /dashboard/equipe/semaine/chiffre, le N-1 de la semaine, le coefficient, les grosses commandes et les creux"`

### Task 3: L'écran lit le chiffre et l'applique à l'assistant

**Files:**
- Modify: `panel/public/dashboard/equipe.js` (`ouvrirAssistant`, `rendAssistant`, `asUne` pied, `asTrois`, `asQuatre`)
- Modify: `panel/tools/videos/mocks/20_equipe.js` (la route, données fictives : coef 1,06, N-1 du maquette)

**Interfaces:**
- Consumes: la réponse de la Tâche 2.
- Produces (dans `equipe.js`) :
  - `A.N` (la réponse) et `A.Nerr` ; lue dans le `Promise.all` d'`ouvrirAssistant` par `lire('/dashboard/equipe/semaine/chiffre', { du })`, attrapée.
  - `asPlanning(A, P): P'` — la copie où, pour chaque jour à venir (`!(J.ca > 0)`) qui a `caN1`, `objectif = round(caN1 × coef.valeur, 2)` et `n1 = {ca, coef, date}` ; `P'.chiffre = 'n1' | 'mois'` (`'n1'` si un jour au moins a pris le N-1). Mémorisée sur `A` par `P` (même objet → même copie).
  - Tous les appels `asBilan(P, …)`, `asPropositions(P, …)` et `asJour` de l'assistant reçoivent `asPlanning(A, P)`.
  - `asPied(A, P): string` — `CA de la semaine : <b>13 674 €</b> (N-1 +6 %) · budget <b>148–174 h</b>` ; sans N-1 : la phrase d'aujourd'hui (« Le CA planifié de la semaine : … (comptoir + B2B) »), suivie de ` · pas de N-1` et du motif au survol.
  - `asTrois` et `asQuatre` : « Le chiffre d'affaires planifié est de … (comptoir + B2B) » devient « … (N-1 +6 %) » quand `P'.chiffre === 'n1'`.

- [ ] **Step 1:** Ajouter la route au mock (`p === '/dashboard/equipe/semaine/chiffre'` : les 7 jours de la semaine demandée, `caN1` [1520, 1610, 1580, 1700, 1890, 2450, 2150], `coef.valeur` 1.06, commandes le jeudi (420 €) et le samedi (610 € + 285 €), creux `[[840, 900]]` chaque jour).
- [ ] **Step 2:** Capture « avant code » de l'étape 3 avec le script de la maquette (`node <scratch>/maq5.cjs`) : le CA lu doit être 13 660 € (le budget du mois du mock).
- [ ] **Step 3:** Implémenter `A.N`, `asPlanning`, `asPied` et les deux libellés.
- [ ] **Step 4: Vérifier à l'écran** (site assemblé, `php -S`, fausse API) : pied de l'étape 1 = « CA de la semaine : 13 674 € (N-1 +6 %) · budget 148–174 h » ; étape 3 = « … est de 13 674 € (N-1 +6 %) » ; puis la route rendue en 403 dans le mock : l'assistant s'ouvre, pied d'aujourd'hui, aucune erreur JS.
- [ ] **Step 5: Commit** — `git commit -m "Mon équipe : l'assistant prend le CA N-1 × coefficient (repli : le budget du mois)"`

### Task 4: Le tableau de l'étape 1 (variante A)

**Files:**
- Modify: `panel/public/dashboard/equipe.js` (`asUne`)
- Modify: `panel/public/dashboard/equipe.css` (près de `.eqp-as-jours`, l. 456)

**Interfaces:**
- Consumes: `asPlanning`, `asBilan` (Tâche 3).
- Produces: `asTableau(A, P, L): string` — remplace `jours(LR)` dans la carte « recopie » quand `asPlanning(A, P).chiffre === 'n1'` ; sinon la rangée de vignettes d'aujourd'hui reste. `<table class="eqp-as-t">` : en-tête (vide, 7 jours `court(date)`, `Semaine`) ; lignes « Heures prévues » (`fH`, classe `bon` dans [min, max], `trop` au-dessus), « Budget » (`fHn(min)–fHn(max) h`, `title` en euros et « cible → rouge »), « CA (N-1 +6 %) » (`fE`, `title` = « N-1 du {date N-1} : {caN1} × {coef} » ; un jour au budget du mois : « budget du mois » au survol et le chiffre en `--muted`), « Commandes N-1 » (somme du jour en `--prize-ink`, `title` = le détail heure · client · montant ; `·` sinon). Colonne Semaine en gras, filet gauche. `min = cible/100 × CA ÷ moy`, `max = rouge/100 × CA ÷ moy`, `moy` = celui d'`asBilan(P', LR)`.

- [ ] **Step 1:** Implémenter `asTableau` et son CSS (`.eqp-as-t` : reprendre les règles de `injA.css` de la maquette, avec les jetons du design system).
- [ ] **Step 2: Vérifier à l'écran** : capture de l'étape 1 à 1440 × 900, `deviceScaleFactor: 2`, posée à côté de `panel/docs/maquettes/assistant-chiffre-n1/apres.png` ; le vendredi « 28 h » en rouge, « 148–174 h » en Semaine, « 1 315 € » de commandes ; sans N-1 (mock sans `caN1`) : les vignettes d'aujourd'hui.
- [ ] **Step 3: Commit** — `git commit -m "Mon équipe : l'étape 1 de l'assistant, le tableau heures · budget · CA N-1 · commandes"`

### Task 5: Les propositions coupent d'abord dans les temps morts

**Files:**
- Modify: `panel/public/dashboard/equipe.js` (`asPropositions`)

**Interfaces:**
- Consumes: `A.N.jours[].creux` (Tâche 2).
- Produces: `asPropositions(P, L0, creux)` — `creux` : `{date: [[de, a], …]}` (minutes). Chaque candidat porte `mort` = les minutes retirées qui tombent dans un creux du jour. Choix : le candidat de plus grand `mort > 0` d'abord, puis le plus d'euros (aujourd'hui : le plus d'euros seul). Pour raccourcir, entre finir plus tôt et commencer plus tard, le côté qui a le plus de minutes en creux, puis le plus long. La description ajoute « Dont {fH(mort/60)} dans un temps mort habituel ({hh(a)}–{hh(b)}). » quand `mort ≥ 15`.

- [ ] **Step 1:** Implémenter ; l'appel d'`asTrois` passe `creux` tiré de `A.N` (rien sans `A.N` : la règle d'aujourd'hui).
- [ ] **Step 2: Vérifier à l'écran** (mock : creux 14 h–15 h chaque jour) : à l'étape 3, la première proposition retire des heures entre 14 h et 15 h et le dit ; aucune proposition ne laisse le comptoir ou une section sans personne (le contrôle d'aujourd'hui, inchangé).
- [ ] **Step 3: Commit** — `git commit -m "Mon équipe : les propositions de l'assistant coupent d'abord dans les temps morts habituels"`

### Task 6: La documentation et les tests complets

**Files:**
- Modify: `panel/src/LISEZMOI.md` (la ligne `equipe.php` : « Le chiffre de l'assistant » ; la ligne du nouveau module `equipe_chiffre.php`)
- Modify: `panel/CLAUDE.md` (Mon équipe : une phrase sur le chiffre N-1 de l'assistant)
- Modify: `panel/docs/maquettes/assistant-chiffre-n1/LISEZMOI.md` + `ecran.png` (la capture de l'écran livré)

- [ ] **Step 1:** Écrire la doc (date, demande de Sam citée, route, règles du coefficient et de la fourchette ; la vidéo 02-07 à retourner).
- [ ] **Step 2:** Lancer : `php shared/bin/tests_noms_globaux.php`, `php shared/bin/test_chargement.php`, `for f in panel/bin/tests_*.php; do php $f >/dev/null || echo ÉCHEC $f; done` → aucun « ÉCHEC » nouveau (comparer avec `git stash` si un test échouait déjà).
- [ ] **Step 3: Commit** puis `git push -u origin claude/elegant-bohr-subibv`.
