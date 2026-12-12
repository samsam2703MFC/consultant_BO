# Briefing du lundi — plan de construction

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** une page « Briefing du lundi » dans le dashboard magasin, imprimable sur une feuille A4, qui répond à trois
questions sur la semaine close — le trafic augmente-t-il, nos clients sont-ils contents, nos vendeuses vendent-elles bien
et des produits à grosse marge — avec les défis de la semaine qui commence.

**Architecture :** un module serveur `panel/src/briefing.php` (préfixe `brf`) assemble des fonctions existantes du Cockpit
(ventes de la semaine et N-1, objectifs, invendus, lignes par ticket, réputation Google, statistiques de vente) derrière
`GET /dashboard/briefing` ; un seul calcul neuf, la marge par vendeuse, s'ajoute au relevé quotidien des tickets
(`pvLignesJour`). L'écran est un module vanilla JS (`briefing.js`) monté par `dashboard.js`, dont la feuille d'impression
reproduit la maquette A4.

**Tech Stack :** PHP 8 (pas de framework), MySQL (`ceo_app_setting`, table `panel_briefing_reponse`), JS sans
compilation, CSS ; tests en scripts PHP (`php panel/bin/tests_briefing.php`) ; contrôle visuel par Playwright.

**Spec :** `docs/superpowers/specs/2026-12-12-briefing-lundi-design.md` · maquette validée
`panel/docs/maquettes/briefing-lundi/maquette.html` (capture `briefing-lundi-a4.png`).

## Global Constraints

- Une seule feuille A4 portrait à l'impression (`@page{size:A4;margin:0}`, page 210 × 297 mm, marges 14/14/10 mm).
- Design system (`docs/DESIGN_SYSTEM.md` §3, §4, §7.2, §7.8, §7.9, §7.12, §13.4) : Gotham 400 = `Gotham_Medium.otf`,
  700 = `Gotham_Regular.otf`, 700 seulement pour les chiffres clés et « BRIEFING DU LUNDI » ; jetons `--ink #1c1a17`,
  `--muted #7a736a`, `--line #e6e0d8`, `--accent #8D1D2C`, `--green #3f7a52`, `--prize #B0792A`, `--prize-ink #7A5207`,
  graphiques `--chart-real #B03048`, `--chart-goal #1B6FA8` ; aucun badge ni pastille d'état (couleur du texte + point de
  8 px) ; aucun emoji, icônes SVG au trait ; ni dégradé, ni ombre ; « ★ », « → », « ☐ » jamais en texte.
- Préfixe global unique **`brf`** (vérifié par `php shared/bin/tests_noms_globaux.php`).
- Accès : la route exige `?shop=` (ou `shop` dans le corps) ; jamais le nom, l'identifiant ou le volume d'un autre magasin.
- Par vendeuse : seulement le prénom, les articles par ticket et la marge en % — jamais un montant en euros.
- Vendeuse retenue pour le « Top de la semaine » : au moins **100 tickets** dans la semaine.
- Semaine = lundi → dimanche close ; d'office la semaine passée ; sélecteur limité aux **12** dernières semaines closes.
- Poubelles en % du chiffre (coût des invendus ÷ CA), repère **3 %**.
- Cible Google = `reputationCible()` (4,5 par défaut).
- Réponses : « Oui » / « Presque » / « Pas encore » (règles de la spec, Task 2).
- Montants « 8 900 € » (espace insécable U+00A0 pour les milliers, virgule décimale, € après), pourcentages « 6 % ».
- Défis : `semaine` = lundi de la semaine où le défi se joue ; questions du siège dans le réglage `brfQuestions`.
- Mise en ligne : PR vers `claude/new-session-deedox` avec sa ligne dans `shared/deploy.trigger`, puis avance rapide de
  `claude/deploiement-application-serveur-lmz1bm` (`shared/CLAUDE.md`).

## Review Focus

1. **Magasin sans N-1** (ouvert il y a moins d'un an) : pas de réponse « Oui/Non » au trafic, la phrase « pas d'an passé à
   comparer », pas de « +0 % ». → test `trafic sans N-1` (Task 2).
2. **Semaine sans avis Google** : la note seule, pas de réponse ni d'avis cité ; un avis ≤ 2 étoiles ne donne jamais
   « Oui ». → tests `clients sans avis`, `clients avis 2 étoiles` (Task 2).
3. **Marge par vendeuse inconnue** (jours pas encore recomptés, produits sans coût) : « marge à venir », jamais « 0 % »,
   et la vendeuse n'est pas exclue du top sur ce seul motif. → test `vendeuse marge inconnue` (Task 2), `relevé ancien
   sans marge` (Task 1).
4. **Objectif absent** (aucun budget pour le mois) : la référence dit « objectif à fixer », le mot de la semaine ne
   prétend pas qu'il est atteint. → test `mot sans objectif` (Task 2).
5. **Une source muette** (TF Buddy, Google, statistiques) : sa partie dit « indisponible » et la raison, les autres
   s'affichent ; jamais une page blanche. → test `assemblage source muette` (Task 3).

---

### Task 1 : la marge par vendeuse dans le relevé quotidien des tickets

**Files :**
- Modify : `shared/src/panel_ventes.php` (`pvLignesJour`, `PV_LIGNES_VERSION`)
- Create : `panel/bin/tests_briefing.php` (première section)

**Interfaces :**
- Produces : `pvMargeLignes(array $lignes, int $sid, callable $ht, array $couts): array` → `['vH' => float, 'cC' => float, 'vCH' => float]`
  — `vH` CA hors TVA de toutes les lignes, `vCH` CA HT des seules lignes dont le produit a un coût, `cC` coût de recette de
  ces lignes (coût unitaire × quantité). Ligne : `id_product`, `quantity`, `total_gross_value_after_discount` (TTC).
- Produces : dans le cache `pvL{sid}:{jour}`, chaque vendeuse `e[emp]` gagne `vH`, `vCH`, `cC` (arrondis à 2 décimales).
  `PV_LIGNES_VERSION = 4` : la routine de rattrapage existante (celle qui recompte les jours sous la version, budgétée)
  les recompte, du plus récent au plus ancien.

- [ ] **Step 1 : écrire les tests** (`panel/bin/tests_briefing.php`, gabarit de `panel/bin/tests_bundles.php` : classe `Db`
  vide, `setting()` neutre, `verifie()`, sortie `exit($ko === 0 ? 0 : 1)`)

```php
// coûts : produit 1 = 0,684 €/pièce ; produit 2 sans coût ; HT = TTC / 1,06
$ht = static fn (int|string $id, float $v): float => $v / 1.06;
$r = pvMargeLignes([
    ['id_product' => 1, 'quantity' => 2, 'total_gross_value_after_discount' => 3.60],
    ['id_product' => 2, 'quantity' => 1, 'total_gross_value_after_discount' => 2.12],
], 4, $ht, [1 => 0.684]);
verifie('marge lignes : CA HT total', abs($r['vH'] - 5.40) < 0.01);
verifie('marge lignes : CA HT chiffré', abs($r['vCH'] - 3.40) < 0.01);
verifie('marge lignes : coût', abs($r['cC'] - 1.368) < 0.001);
verifie('marge lignes : vide', pvMargeLignes([], 4, $ht, []) === ['vH' => 0.0, 'cC' => 0.0, 'vCH' => 0.0]);
verifie('version du relevé', PV_LIGNES_VERSION === 4);
```

- [ ] **Step 2 : lancer** `php panel/bin/tests_briefing.php` → KO (`pvMargeLignes` inconnue).
- [ ] **Step 3 : écrire `pvMargeLignes`** dans `shared/src/panel_ventes.php` ; dans `pvLignesJour`, initialiser
  `'vH' => 0.0, 'vCH' => 0.0, 'cC' => 0.0` avec la vendeuse, additionner `pvMargeLignes($lignes, $sid, $ht, $couts)` par
  ticket (`$ht = phHtProduit($sid)` et `$couts = coutsPanelMagasin($sid)` lus une fois avant la boucle, `function_exists`
  sinon HT = TTC / 1,06 et coûts vides), arrondir avec `tq` ; passer `PV_LIGNES_VERSION` à 4.
- [ ] **Step 4 : lancer** `php panel/bin/tests_briefing.php` → tout `ok` ; puis `php shared/bin/tests_noms_globaux.php` et
  `php shared/bin/test_chargement.php` → OK.
- [ ] **Step 5 : commit** `git add shared/src/panel_ventes.php panel/bin/tests_briefing.php` ·
  `git commit -m "Relevé des tickets : CA HT et coût de recette par vendeuse (marge du briefing du lundi)"`

### Task 2 : les règles du briefing (fonctions pures)

**Files :**
- Create : `panel/src/briefing.php` (règles seulement dans cette tâche)
- Modify : `panel/bin/tests_briefing.php`

**Interfaces :**
- Consumes : les champs `t`, `l`, `vH`, `vCH`, `cC` des vendeuses (Task 1).
- Produces :
  - `brfSemaine(string $date, string $aujourdhui): array` → `['du', 'au', 'iso', 'suivante' => ['du', 'au', 'iso']]` :
    la semaine CLOSE qui contient `$date` ; une date de la semaine en cours ou future → la semaine passée.
  - `brfSemainesPermises(string $aujourdhui): array` → les 12 lundis des semaines closes, du plus récent au plus ancien.
  - `brfReponseTrafic(array $semaines): ?string` — `$semaines` = 8 entrées `['tickets' => int, 'n1' => ?int]`, la dernière
    = semaine briefée ; `null` si la dernière n'a pas de N-1 ; `'oui'` si la dernière ET plus de la moitié des semaines
    ayant un N-1 sont au-dessus ; `'presque'` si l'une des deux ; sinon `'pas_encore'`.
  - `brfReponseClients(?float $moyenneSemaine, ?int $plusBas, float $cible): ?string` — `null` sans avis ; `'oui'` si
    moyenne ≥ cible et plus bas ≥ 3 ; `'presque'` si moyenne ≥ 4 ; sinon `'pas_encore'`.
  - `brfReponseVendeuses(?float $articles, ?float $objectif, ?float $marge, ?float $margeAvant): ?string` — `null` si
    articles inconnus ; `$objectif` null (aucun objectif réglé) = les articles de la semaine d'avant, passés par
    l'appelant ; `'oui'` si articles ≥ objectif et (marge inconnue ou marge ≥ margeAvant) ; `'presque'` si l'un des
    deux ; sinon `'pas_encore'`.
  - `brfVendeuses(array $jours, array $prenoms, ?float $objectif, ?float $margeMagasin): array` — `$jours` = liste des
    `e` d'un relevé par jour de la semaine ; somme par vendeuse ; garde celles de **20 tickets au moins** ; ligne
    `['id', 'prenom', 'tickets', 'articles' => ?float (l/t, 2 déc.), 'marge' => ?float (% = 100 × (vCH − cC) / vCH, 1 déc.,
    null si vCH = 0), 'mot' => string, 'ton' => 'ok'|'or'|'neutre']`, triées par articles décroissants ; mots :
    `top` (la meilleure en articles parmi celles de 100 tickets et plus ; égalité → la meilleure marge) « Top de la
    semaine » · « Objectif atteint » · `marge ≥ margeMagasin` et sous l'objectif « Belle marge, encore 0,12 article ! » ·
    marge < margeMagasin et sous l'objectif « Proposer les produits ci-dessous » · première semaine vue (`'nouvelle' => true`
    dans `$prenoms[id]`) « Bienvenue ! ».
  - `brfTopMarge(array $categories, int $n = 2): array` — `$categories` = les `categories` d'`ep_stats_ventes`
    (`groupe`, `produits[]` avec `nom`, `vH`, `mH`) ; famille = `explode(' · ', groupe)[0]` ; produits avec `mH` connu et
    vendus (`vH > 0`) ; marge % = 100 × mH / vH ; `[famille => [['nom', 'marge'], …]]`, familles dans l'ordre du CA.
  - `brfMot(array $faits): array` → `['titre' => string, 'detail' => string]` à partir de `trafic`, `clients`,
    `vendeuses` (réponses), `objectifPct` (?float), `place` (?array{rang, sur, avant}), `top` (?array{prenom, articles,
    marge}), `objectifSuivant` (?float).
  - `brfEuros(float $v): string` (« 8 900 € », U+00A0) et `brfPct(float $v, int $dec = 1): string` (« 2,0 % »).

- [ ] **Step 1 : écrire les tests** (ajouter à `tests_briefing.php`, `require __DIR__ . '/../src/briefing.php'`)

```php
verifie('semaine close', brfSemaine('2026-12-09', '2026-12-09')['du'] === '2026-11-30');
verifie('semaine d’une date passée', brfSemaine('2026-12-03', '2026-12-09') === brfSemaine('2026-12-01', '2026-12-09'));
verifie('semaine suivante', brfSemaine('2026-12-03', '2026-12-09')['suivante']['du'] === '2026-12-07');
verifie('12 semaines permises', count(brfSemainesPermises('2026-12-09')) === 12);
$s = fn (array $t, array $n) => array_map(fn ($a, $b) => ['tickets' => $a, 'n1' => $b], $t, $n);
verifie('trafic oui', brfReponseTrafic($s([10,11,9,12,11,12,12,13], [10,10,10,10,10,10,10,12])) === 'oui');
verifie('trafic presque', brfReponseTrafic($s([9,9,9,9,9,9,9,13], [10,10,10,10,10,10,10,12])) === 'presque');
verifie('trafic sans N-1', brfReponseTrafic($s([10,11], [null, null])) === null);
verifie('clients oui', brfReponseClients(4.7, 3, 4.5) === 'oui');
verifie('clients sans avis', brfReponseClients(null, null, 4.5) === null);
verifie('clients avis 2 étoiles', brfReponseClients(4.6, 2, 4.5) === 'presque');
verifie('vendeuses oui', brfReponseVendeuses(1.52, 1.50, 72.0, 71.0) === 'oui');
verifie('vendeuses presque', brfReponseVendeuses(1.42, 1.50, 72.0, 71.0) === 'presque');
$j = [[7 => ['t' => 160, 'l' => 253, 'vH' => 1000.0, 'vCH' => 1000.0, 'cC' => 240.0],
       8 => ['t' => 150, 'l' => 207, 'vH' => 900.0, 'vCH' => 0.0, 'cC' => 0.0],
       9 => ['t' => 12, 'l' => 30, 'vH' => 50.0, 'vCH' => 50.0, 'cC' => 10.0]]];
$v = brfVendeuses($j, [7 => ['prenom' => 'Julie'], 8 => ['prenom' => 'Laura'], 9 => ['prenom' => 'Zoé']], 1.50, 72.0);
verifie('vendeuse top', $v[0]['prenom'] === 'Julie' && $v[0]['mot'] === 'Top de la semaine' && $v[0]['marge'] === 76.0);
verifie('vendeuse marge inconnue', $v[1]['marge'] === null && $v[1]['mot'] !== 'Proposer les produits ci-dessous');
verifie('vendeuse sous 20 tickets absente', count($v) === 2);
verifie('top marge 2 par famille', count(brfTopMarge([['groupe' => 'Boulangerie · Pains', 'produits' => [
    ['nom' => 'A', 'vH' => 10.0, 'mH' => 8.1], ['nom' => 'B', 'vH' => 10.0, 'mH' => 7.9], ['nom' => 'C', 'vH' => 10.0, 'mH' => 7.0]]]])['Boulangerie']) === 2);
verifie('mot sans objectif', !str_contains(brfMot(['trafic' => 'oui', 'clients' => 'oui', 'vendeuses' => 'presque',
    'objectifPct' => null, 'place' => null, 'top' => null, 'objectifSuivant' => null])['titre'], 'objectif'));
verifie('euros', brfEuros(8900) === "8\u{00A0}900 €");
verifie('pourcent', brfPct(2.0) === '2,0 %');
```

- [ ] **Step 2 : lancer** `php panel/bin/tests_briefing.php` → KO (fonctions `brf*` inconnues).
- [ ] **Step 3 : écrire les fonctions** dans `panel/src/briefing.php` (en-tête : rôle du module, demande de Sam du
  12/12/2026, renvoi à la spec). `brfMot` : titre « Bravo l'équipe : » + les bonnes nouvelles parmi « plus de clients que
  l'an passé » (trafic oui), « des clients contents » (clients oui), « l'objectif atteint » (objectifPct ≥ 100), sinon
  « Nouvelle semaine, nouveaux défis ! » ; détail : « Top vendeuse de la semaine : {prenom}, {articles} article(s) par ticket
  et {marge} de marge. » puis « Cette semaine, on vise {objectifSuivant}. » (chaque morceau omis si sa donnée manque).
- [ ] **Step 4 : lancer** `php panel/bin/tests_briefing.php` et `php shared/bin/tests_noms_globaux.php` → OK.
- [ ] **Step 5 : commit** `git add panel/src/briefing.php panel/bin/tests_briefing.php` ·
  `git commit -m "Briefing du lundi : règles (semaine, réponses, vendeuses, top marge, mot de la semaine)"`

### Task 3 : la route `/dashboard/briefing` et les défis

**Files :**
- Modify : `panel/src/briefing.php`, `shared/public/api/index.php` (require + `brfRoute` dans `route()`, à côté de
  `daRoute`), `shared/bin/tests_acces_magasin.php`, `panel/bin/tests_briefing.php`, `panel/src/LISEZMOI.md` (une ligne :
  fichier, page, routes), `panel/public/dashboard/api-index.json` (régénéré)

**Interfaces :**
- Consumes : Task 2 ; existants : `vsPeriodes('semaine', $du, 8)`, `vsLireMagasin`, `vsMagasin` (tickets, CA, `n1`) ;
  `resObjectifsJours($shop, $jours)` (somme des 7 jours, semaine briefée et suivante) ; `invBilan($shop, $du, $au, null)`
  (`cout`) ÷ CA de la semaine (et la semaine d'avant pour l'écart) ; `invLignes` pour les 3 produits les plus jetés
  (pièces) ; `pvLignesJour($shop, $jour, $cout)` pour les 7 jours (+ les 7 d'avant pour la marge et les articles d'avant ; une
  vendeuse absente de la semaine d'avant reçoit `'nouvelle' => true`) ;
  `venteCrossTarget(motReglage('venteCrossTargets') ?: [], (string) $shop, substr($du, 0, 7))` ; prénoms
  `venteEmployes()` (premier mot du nom) ; `reputationFiche((string) $shop)`, `reputationCible()`, avis
  `Db::rows('SELECT rating, comment, reviewed_at FROM mar_avis WHERE shop_id = ? AND reviewed_at >= ? AND reviewed_at < ?')` ;
  `ep_stats_ventes()` en échangeant `$_GET` (`['shop' => $shop, 'vue' => 'semaine', 'date' => $du]`, motif de
  `dsControles` dans `dashboard_semaine.php`) → `categories` ; place dans le réseau : `ep_ventes_reseau()` (`$_GET` =
  `['vue' => 'semaine', 'date' => $du, 'n' => 2]`), rang de l'évolution du CA vs N-1 parmi les magasins qui ont un N-1,
  semaine briefée et précédente — on ne garde que `rang`, `sur`, `avant`.
- Produces :
  - `brfSchema(): void` — `panel_briefing_reponse (id, shop_id INT UNSIGNED, semaine DATE, question VARCHAR(20), texte
    VARCHAR(300), cible DECIMAL(10,2) NULL, par VARCHAR(80), le DATETIME, UNIQUE (shop_id, semaine, question))`, garde
    `static $fait`.
  - `brfQuestions(): array` — `setting('brfQuestions')` sinon le défaut :
    `[['cle' => 'trafic', 'titre' => 'Le trafic', 'indicateur' => 'clients'], ['cle' => 'clients', 'titre' => 'Les clients',
    'indicateur' => 'google'], ['cle' => 'vendeuses', 'titre' => 'Les vendeuses', 'indicateur' => 'articles']]`, cible du
    réseau facultative par question (`cible`).
  - `brfAssembler(int $shop, string $date): array` → `{semaine, permises, entete{magasin, place}, mot{titre, detail},
    chiffres{objectifPct, objectifRealise, objectifCible, objectifSuivant, caN1Pct, poubellesPct, poubellesEcart},
    trafic{reponse, tickets, n1, ecartPct, ecart, semaines[{iso, tickets, n1}], auDessus, sur}, clients{reponse, note,
    avis, semaineN, semaineMoyenne, meilleur{note, texte, jour}, plusBas{note, texte, jour}}, vendeuses{reponse, objectif,
    margeMagasin, lignes[]}, aPousser{familles}, defis[{cle, titre, indicateur, texte, cible, valeur, avant{texte, valeur}}]}` ;
    chaque partie enveloppée : une exception ou une source `null` → `['indispo' => true, 'raison' => '…']` pour CETTE
    partie. Mis en cache `brf:{shop}:{du}` (`setting`), définitif quand la semaine est close depuis 7 jours, sinon une heure.
  - `brfDefisEcrire(int $shop, string $semaine, array $reponses, string $par): array` — `$reponses` = `[cle => ['texte',
    'cible']]`, clés de `brfQuestions()` seulement, texte rogné à 300, cible numérique ou `null` ; `semaine` doit être un
    lundi de la semaine en cours ou suivante (sinon 422) ; remplace (`ON DUPLICATE KEY UPDATE`) ; vide le cache du briefing.
  - `brfRoute(string $method, string $path): ?array` — `GET /dashboard/briefing?shop=&date=` (shop requis, 400 sinon ;
    date hors des 12 semaines → la plus proche) ; `POST /dashboard/briefing/defis {shop, semaine, reponses}`.

- [ ] **Step 1 : écrire les tests** — dans `tests_briefing.php` : `brfAssembler` avec les sources remplacées par des
  fonctions d'essai (déclarer `vsPeriodes`, `vsLireMagasin`, `vsMagasin`, `resObjectifsJours`, `invBilan`, `invLignes`,
  `pvLignesJour`, `venteCrossTarget`, `motReglage`, `venteEmployes`, `reputationFiche`, `reputationCible`, `ep_stats_ventes`,
  `ep_ventes_reseau` avant le `require`) :

```php
$b = brfAssembler(4, '2026-12-03');
verifie('assemblage semaine', $b['semaine']['du'] === '2026-11-30');
verifie('assemblage parties', isset($b['trafic'], $b['clients'], $b['vendeuses'], $b['aPousser'], $b['defis']));
verifie('assemblage pas d’autre magasin', !str_contains(json_encode($b), 'Halle'));   // nom d'un autre magasin du stub
$GLOBALS['brf_test_google_muet'] = true;                                              // reputationFiche → null
$b = brfAssembler(4, '2026-12-03');
verifie('assemblage source muette', !empty($b['clients']['indispo']) && empty($b['trafic']['indispo']));
verifie('défis : clé inconnue refusée', brfDefisEcrire(4, '2026-12-07', ['inconnue' => ['texte' => 'x']], 'Sam')['ok'] === false);
```

  — dans `shared/bin/tests_acces_magasin.php` : une session du magasin 4 → `GET /dashboard/briefing?shop=4` permis,
  `?shop=5` refusé (403), sans `shop` → 400 ; `POST /dashboard/briefing/defis` avec `shop` 5 → 403.
- [ ] **Step 2 : lancer** `php panel/bin/tests_briefing.php` et `php shared/bin/tests_acces_magasin.php` → KO.
- [ ] **Step 3 : écrire** `brfSchema`, `brfQuestions`, `brfAssembler`, `brfDefisEcrire`, `brfRoute` ; câbler dans
  `shared/public/api/index.php` ; ligne dans `LISEZMOI.md` ; `python3 panel/tools/dashboard-api-index.py`.
- [ ] **Step 4 : lancer** `php panel/bin/tests_briefing.php`, `php shared/bin/tests_acces_magasin.php`,
  `php shared/bin/tests_noms_globaux.php`, `php shared/bin/test_chargement.php` → OK.
- [ ] **Step 5 : commit** `git commit -m "Briefing du lundi : route du dashboard, assemblage des sources, défis de la semaine"`
  (fichiers ci-dessus).

### Task 4 : la page du dashboard et son impression A4

**Files :**
- Create : `panel/public/dashboard/briefing.js`, `panel/public/dashboard/briefing.css`
- Modify : `panel/public/dashboard/index.html` (`<link>` et `<script>` avant `dashboard.js`),
  `panel/public/dashboard/dashboard.js` (vue `briefing` : liste des vues permises ligne 41, entrée `['briefing',
  'Briefing du lundi', 'cal']` en tête du groupe « Les chiffres » ligne ~9800, listes `sans` du sélecteur de date, montage
  comme `offres` ligne ~10825, rafraîchissement ligne ~230), `panel/bin/tests_briefing.php`

**Interfaces :**
- Consumes : `GET /dashboard/briefing` (Task 3), forme `brfAssembler`.
- Produces : `window.DashBriefing = { racine(shop, {apiBase, nomShop, aller}) → HTMLElement, relire() }`.

- [ ] **Step 1 : écrire les tests** (dans `tests_briefing.php`, lecture des fichiers comme les autres tests du dashboard)

```php
$js = file_get_contents(__DIR__ . '/../public/dashboard/briefing.js');
$css = file_get_contents(__DIR__ . '/../public/dashboard/briefing.css');
$dash = file_get_contents(__DIR__ . '/../public/dashboard/dashboard.js');
verifie('écran : module', str_contains($js, 'window.DashBriefing'));
verifie('écran : vue câblée', str_contains($dash, "'briefing'") && str_contains($dash, 'DashBriefing.racine'));
verifie('écran : A4', str_contains($css, '@page') && (str_contains($css, 'size: A4') || str_contains($css, 'size:A4')));
verifie('écran : pas d’emoji ni ★', preg_match('/[\x{1F300}-\x{1FAFF}\x{2605}\x{2192}]/u', $js . $css) === 0);
verifie('écran : pas de dégradé ni d’ombre', !preg_match('/gradient|box-shadow/', $css));
verifie('écran : pas de 500/600', !preg_match('/font-weight:\s*(500|600)/', $css));
```

- [ ] **Step 2 : lancer** → KO.
- [ ] **Step 3 : écrire `briefing.js` et `briefing.css`** en reprenant la maquette `maquette.html` bloc pour bloc (en-tête,
  mot de la semaine, quatre chiffres, questions 1-2 côte à côte, question 3, à pousser, défis, pied « Page 1 / 1 ») ;
  barre d'outils à l'écran seulement (`@media print` la masque) : sélecteur de semaine (les 12 `permises`), « Imprimer »
  (`window.print()`, le rail et la barre du dashboard masqués à l'impression), « Présenter » (plein écran,
  `requestFullscreen`, la feuille agrandie) ; courbe et étoiles en SVG ; une partie `indispo` affiche « Indisponible » et
  sa raison au survol, à sa place ; réponse en tête de chaque question (« Oui » vert, « Presque » or, « Pas encore »
  `--muted-2`, rien si `null`).
- [ ] **Step 4 : lancer** `php panel/bin/tests_briefing.php` → OK ; contrôle visuel : servir le dashboard avec une réponse
  d'essai (le JSON d'un `brfAssembler` des stubs de Task 3) et capturer avec Playwright à 794 × 1123 et en PDF
  (`page.pdf({preferCSSPageSize: true})`) → **1 page** (`pdfinfo`), rien ne déborde (`scrollWidth` = `clientWidth` de chaque
  bloc) ; comparer à `briefing-lundi-a4.png`.
- [ ] **Step 5 : commit** `git commit -m "Briefing du lundi : la page du dashboard magasin et sa feuille A4"`.

### Task 5 : écrire les défis depuis la page

**Files :**
- Modify : `panel/public/dashboard/briefing.js`, `panel/public/dashboard/briefing.css`, `panel/bin/tests_briefing.php`

**Interfaces :**
- Consumes : `POST /dashboard/briefing/defis` (Task 3) ; `DashTfb.confirmer` n'est pas nécessaire (rien d'irréversible).

- [ ] **Step 1 : écrire le test** : `str_contains($js, "'/dashboard/briefing/defis'")` et la présence d'un champ par
  question (`data-defi=`).
- [ ] **Step 2 : lancer** → KO.
- [ ] **Step 3 : écrire** : à l'écran, sous chaque défi de la semaine qui commence, « Écrire notre réponse » ouvre un champ
  (300 caractères) et la cible (facultative, vide = celle du réseau) ; « Enregistrer » poste, puis relit le briefing ; à
  l'impression, seul le texte enregistré paraît.
- [ ] **Step 4 : lancer** `php panel/bin/tests_briefing.php` → OK ; à la main : écrire une réponse, recharger, elle reste ;
  imprimer → pas de champ visible.
- [ ] **Step 5 : commit** `git commit -m "Briefing du lundi : les réponses du magasin aux défis de la semaine"`.

### Task 6 : mise en ligne

**Files :**
- Modify : `shared/deploy.trigger`, `CLAUDE.md` du domaine `panel/` (une ligne : le briefing du lundi, ses fichiers, la
  marge par vendeuse dans le relevé)

- [ ] **Step 1 : lancer toute la batterie** : `php shared/bin/tests_noms_globaux.php`, `php shared/bin/test_chargement.php`,
  `for f in */bin/tests_*.php; do php "$f" || echo "KO $f"; done` → aucun KO.
- [ ] **Step 2 : ajouter la ligne** de `shared/deploy.trigger` (date, « Briefing du lundi ») et la ligne de
  `panel/CLAUDE.md`.
- [ ] **Step 3 : commit et PR** vers `claude/new-session-deedox` (description : ce que fait la page, la marge par vendeuse
  et le recomptage étalé des jours déjà relevés, les captures) ; après fusion, avance rapide de la branche de déploiement.
- [ ] **Step 4 : après la mise en ligne** : ouvrir le briefing d'un magasin réel, vérifier les chiffres contre les écrans
  Semaine, Poubelles et Ventes du Cockpit pour la même semaine, et l'impression sur une page.
