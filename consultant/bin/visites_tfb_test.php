#!/usr/bin/env php
<?php
declare(strict_types=1);
/**
 * Porte du lot 2 des visites (10/12/2026) : sur l'environnement de TEST de TF Buddy, une tâche sans fréquence, rangée dans
 * une checklist « Visite · … » sans poste de travail, devient-elle visible des employés du magasin ?
 *
 * Le script se connecte avec le compte de test (clés erp_cles `{préfixe}base`, `{préfixe}phone`, `{préfixe}password`,
 * préfixe `pil_tfbuddy_test_` par défaut) par PanelApi::utiliser() : ni le compte ni le jeton de production en cache ne
 * servent. Il choisit un magasin (le premier de /consultant/shops, ou --shop=), lit ses employés, crée une section, une
 * catégorie, une sous-catégorie « Visites (essai) », une tâche « Essai visite · sans fréquence » (frequency null, photo
 * demandée), une checklist « Visite · Essai » sans poste, y range la tâche ; relit /employees/{e}/tasks de chaque
 * employé, /consultant/shops/{s}/tasks, /consultant/shops/{s}/checklists et /shops/{s}/tasks/{t}/eligible-employees (ces
 * deux-là avec `?date=` du jour, requis par le contrat) ; puis supprime tout, dans l'ordre inverse. Chaque création est
 * relue avant la lecture (structure, tâche sans fréquence, checklist, tâche dans la checklist), chaque suppression aussi :
 * rien ne se conclut, et « tout supprimé » ne se dit, que sur ce que les relectures montrent. La visibilité se juge au
 * numéro de la tâche seul. Rien n'est écrit en production : une base égale à celle de production est
 * refusée.
 *
 *   php consultant/bin/visites_tfb_test.php [--shop=ID] [--cles=préfixe_] [--rapport=chemin.json] [--racine=/var/www/…]
 *
 * La sortie standard ne porte qu'un résumé (le dépôt est public, ses journaux d'actions aussi) : jamais un identifiant,
 * un jeton ni un numéro de téléphone ; le détail des appels (sans les identifiants) va à --rapport.
 *
 * La porte : sur une sortie 0, et sur elle seule, le script pose dans le cockpit (il tourne sur son serveur, avec sa base) le
 * réglage `visitesTfbOuvert` = {le, base (le nom d'hôte de test seul), resume}, par settingEcrire ; tant qu'il manque, le
 * cockpit n'écrit rien chez TF Buddy (consultant/src/visites_tfb.php, vtEcrituresOuvertes). Une autre issue ne le pose ni ne
 * l'efface. Une base injoignable se dit sur une ligne, et la sortie reste celle de l'essai.
 *
 * Sortie : 0 invisible pour les employés (la visite peut y ranger ses tâches ; jamais sur la seule liste des employés évalués,
 * le repli quand GET /shops/{id}/employees est refusé) ; 3 visible pour les employés (arrêt du
 * lot) ; 2 rien de conclu (clés absentes, base de production, magasin ou employés introuvables — la raison en clair, p. ex.
 * « liste des employés refusée (droits du compte de test) » —, refus du panel, création non confirmée par sa relecture).
 */

const VT_TACHE = 'Essai visite · sans fréquence';
const VT_CHECKLIST = 'Visite · Essai';
const VT_STRUCTURE = 'Visites (essai)';
const VT_DESCRIPTION = 'Essai du lot 2 des visites : à supprimer';   // sans description, la création rend 201 et inserted_id 0
const VT_PREFIXE = 'pil_tfbuddy_test_';
/** La raison dite quand la liste des employés n'est que celle des évalués et que la tâche n'y est pas vue. */
const VT_LISTE_PARTIELLE = 'liste partielle des employés (évalués seulement) : rien de conclu — donner au compte de test l\'accès propriétaire au magasin, ou un magasin dont il est propriétaire';

/** Les trois noms de clés du compte de test. */
function vtNomsCles(?string $prefixe): array
{
    $p = ($prefixe === null || $prefixe === '') ? VT_PREFIXE : $prefixe;
    return [$p . 'base', $p . 'phone', $p . 'password'];
}

/** Vrai si $base est une adresse web qui n'est PAS celle de production (même hôte, casse et port exclus). */
function vtBaseSure(string $base, string $production): bool
{
    $h = strtolower((string) parse_url($base, PHP_URL_HOST));
    $hp = strtolower((string) parse_url($production, PHP_URL_HOST));
    return $h !== '' && $h !== $hp && $h !== 'atelierby.tfbuddy.com';
}

/** Parmi l'inventaire des clés, les NOMS (jamais les valeurs) qui ressemblent à un compte de test de TF Buddy. */
function vtCandidates(array $inventaire): array
{
    $o = [];
    foreach ($inventaire as $l) {
        $n = (string) ($l['cle'] ?? '');
        if ($n !== '' && (stripos($n, 'test') !== false || stripos($n, 'tfbuddy') !== false)) { $o[] = $n; }
    }
    return $o;
}

/**
 * L'identifiant d'une ressource créée, quelle que soit l'enveloppe de la réponse. Le contrat de TF Buddy (POST /tasks,
 * …/checklists, …/structure/…) répond 201 {status, message, inserted_id} : `inserted_id` d'abord.
 */
function vtId(mixed $corps): int
{
    if (!is_array($corps)) { return 0; }
    foreach ([$corps['inserted_id'] ?? null, $corps['data']['inserted_id'] ?? null, $corps['data']['id'] ?? null, $corps['id'] ?? null,
              $corps['data']['data']['id'] ?? null] as $v) {
        if (is_numeric($v) && (int) $v > 0) { return (int) $v; }
    }
    return 0;
}

/**
 * La forme d'une réponse, pour le journal public (Sam, 10/12/2026 : savoir pourquoi une création ne rend pas d'identifiant) :
 * les noms des champs (deux niveaux), la valeur de `inserted_id` / `id` quand c'est un nombre, et `status` / `message`
 * tronqués à 80 caractères ; aucune autre valeur. La réponse entière va au rapport privé.
 */
function vtFormeReponse(mixed $corps): string
{
    if (!is_array($corps)) { return 'corps illisible'; }
    $champs = [];
    foreach ($corps as $k => $v) {
        $champs[] = is_array($v) && $v !== [] && array_keys($v) !== range(0, count($v) - 1)
            ? $k . '{' . implode(', ', array_map('strval', array_keys($v))) . '}' : (string) $k;
    }
    $o = 'champs : ' . ($champs ? implode(', ', $champs) : 'aucun');
    foreach (['inserted_id', 'id'] as $k) {
        if (array_key_exists($k, $corps) && (is_int($corps[$k]) || (is_string($corps[$k]) && ctype_digit($corps[$k])))) { $o .= ' ; ' . $k . ' = ' . $corps[$k]; }
    }
    foreach (['status', 'message'] as $k) {
        if (isset($corps[$k]) && is_scalar($corps[$k])) { $o .= ' ; ' . $k . ' = « ' . mb_substr(trim((string) $corps[$k]), 0, 80) . ' »'; }
    }
    return $o;
}

/**
 * Une suppression annoncée : 2xx, et le `message` du contrat (« Deletion attempted » : le vrai/faux du dépôt de TF Buddy)
 * n'est ni "", ni "0", ni "false". Une réponse sans `message` ou illisible ne compte pas. Le panel peut répondre "1" sans
 * avoir rien supprimé : seule la relecture (vtEssaiTest) dit qu'une chose a disparu.
 */
function vtSupprime(array $x): bool
{
    if ((int) $x['code'] < 200 || (int) $x['code'] >= 300) { return false; }
    $d = is_array($x['data'] ?? null) ? $x['data'] : null;
    if ($d === null || !array_key_exists('message', $d)) { return false; }
    $m = $d['message'];
    if (is_bool($m)) { return $m; }
    if (!is_scalar($m)) { return false; }
    return !in_array(strtolower(trim((string) $m)), ['', '0', 'false'], true);
}

/**
 * Vrai si $corps contient, à n'importe quelle profondeur, un nœud dont l'une des clés $cles vaut $id. Le numéro seul fait foi
 * (les identifiants sont uniques ; un nom relu peut différer : encodage du « · », traduction selon la langue du compte).
 */
function vtContient(mixed $corps, int $id, array $cles = ['id', 'task_id']): bool
{
    if (!is_array($corps)) { return false; }
    foreach ($cles as $c) { if (isset($corps[$c]) && is_numeric($corps[$c]) && (int) $corps[$c] === $id) { return true; } }
    foreach ($corps as $v) { if (is_array($v) && vtContient($v, $id, $cles)) { return true; } }
    return false;
}

/** L'élément d'une liste du panel dont l'une des clés $cles vaut $id, ou null. */
function vtElement(array $liste, int $id, array $cles = ['id']): ?array
{
    foreach ($liste as $e) {
        foreach ($cles as $c) { if (is_array($e) && isset($e[$c]) && is_numeric($e[$c]) && (int) $e[$c] === $id) { return $e; } }
    }
    return null;
}

/**
 * Le numéro d'un élément d'une liste relue qui porte exactement ce nom (le plus grand s'il y en a plusieurs), 0 sinon.
 * Sert quand TF Buddy répond 201 « created » avec inserted_id 0 (10/12/2026) : l'élément d'un essai précédent porte
 * peut-être déjà ce nom.
 */
function vtEssaiParNom(array $liste, string $nom): int
{
    $id = 0;
    foreach ($liste as $e) {
        if (is_array($e) && trim((string) ($e['name'] ?? '')) === $nom && isset($e['id']) && is_numeric($e['id'])) { $id = max($id, (int) $e['id']); }
    }
    return $id;
}

/** Les employés d'une réponse : une liste ({id}…) ou un objet rangé par numéro d'employé (evaluation-summary). */
function vtEmployes(mixed $corps): array
{
    if (!is_array($corps)) { return []; }
    $ids = [];
    foreach (PanelApi::liste($corps) as $e) { if ((int) ($e['id'] ?? $e['employee_id'] ?? 0) > 0) { $ids[] = (int) ($e['id'] ?? $e['employee_id']); } }
    if ($ids === [] && !array_is_list($corps)) {
        foreach ($corps as $k => $v) { if (is_int($k) || ctype_digit((string) $k)) { if ((int) $k > 0 && is_array($v)) { $ids[] = (int) $k; } } }
    }
    return array_values(array_unique($ids));
}

/**
 * L'essai. `$cfg` = ['base', 'phone', 'password'] du compte de TEST ; `$shop` = le magasin voulu, null = le premier.
 * Rend ['ok' (l'essai a conclu), 'visibleEmployes', 'visibleConsultant', 'etapes' => [[quoi, méthode, chemin, code]…],
 * 'nettoye' (tout ce qui a été créé a disparu à la relecture), 'magasin' ?int, 'eligibles' ?int, 'raison' ?string (pourquoi
 * rien n'est conclu, en clair), 'employesSource' ?string].
 *
 * L'essai ne conclut (ok) que si chaque création est confirmée par une relecture : la section, la catégorie et la
 * sous-catégorie dans les lectures de la structure, la tâche dans GET /tasks sans fréquence, la checklist par
 * GET …/checklists/{id}, la tâche dans GET …/checklists/{id}/tasks ; et si chaque lecture de visibilité a répondu.
 * Une suppression ne compte faite que si la relecture ne trouve plus l'élément.
 */
function vtEssaiTest(array $cfg, ?int $shop, ?Closure $adminLire = null): array
{
    $r = ['ok' => false, 'visibleEmployes' => false, 'visibleConsultant' => false, 'etapes' => [], 'nettoye' => true, 'magasin' => null,
        'eligibles' => null, 'raison' => null, 'employesSource' => null];
    PanelApi::utiliser($cfg);
    $appel = static function (string $quoi, string $methode, string $chemin, ?array $corps = null) use (&$r): array {
        $x = PanelApi::requete($methode, $chemin, $corps);
        $r['etapes'][] = [$quoi, $methode, $chemin, (int) $x['code']];
        return $x;
    };
    $reussi = static fn (array $x): bool => $x['code'] >= 200 && $x['code'] < 300;
    // Une liste relue : null si la lecture est refusée ou illisible.
    $liste = static function (string $quoi, string $chemin) use ($appel, $reussi): ?array {
        $x = $appel($quoi, 'GET', $chemin);
        return $reussi($x) && is_array($x['data']) ? PanelApi::liste($x['data']) : null;
    };

    // 1. le magasin et ses employés
    $x = $appel('magasins du consultant', 'GET', '/consultant/shops');
    if (!$reussi($x)) { $r['raison'] = 'liste des magasins refusée'; return $r; }
    $ids = [];
    foreach (PanelApi::liste(is_array($x['data']) ? $x['data'] : []) as $s) { if ((int) ($s['id'] ?? 0) > 0) { $ids[] = (int) $s['id']; } }
    $s = $shop === null ? ($ids[0] ?? 0) : (in_array($shop, $ids, true) ? $shop : 0);
    if ($s <= 0) { $r['raison'] = 'aucun magasin du consultant'; return $r; }
    $r['magasin'] = $s;
    // GET /shops/{id}/employees demande, d'après le contrat, une caisse enregistrée ou un accès propriétaire / ROOT ADMIN ;
    // un compte consultant y est refusé. Repli : GET /shops/{id}/employees/evaluation-summary (jeton seul), rangé par numéro
    // d'employé, mais limité aux employés déjà évalués (liste partielle, dite dans le rapport).
    $emps = [];
    $x = $appel('employés du magasin', 'GET', '/shops/' . $s . '/employees');
    if ($reussi($x)) { $emps = vtEmployes($x['data']); $r['employesSource'] = 'shops/employees'; }
    if ($emps === [] && $adminLire !== null) {
        // Refusé au consultant : la même liste lue avec le compte admin du cockpit (Sam, 10/12/2026), en lecture seule.
        $xa = $adminLire('/shops/' . $s . '/employees');
        $r['etapes'][] = ['employés du magasin (compte admin, lecture)', 'GET', '/shops/' . $s . '/employees', (int) $xa['code']];
        if ($reussi($xa)) { $emps = vtEmployes($xa['data']); $r['employesSource'] = $emps !== [] ? 'shops/employees (compte admin)' : $r['employesSource']; }
    }
    if ($emps === []) {
        $x2 = $appel('employés évalués du magasin', 'GET', '/shops/' . $s . '/employees/evaluation-summary');
        if ($reussi($x2)) { $emps = vtEmployes($x2['data']); $r['employesSource'] = $emps !== [] ? 'evaluation-summary (employés évalués seulement)' : $r['employesSource']; }
    }
    if ($emps === []) {
        $r['raison'] = !$reussi($x) && in_array((int) $x['code'], [401, 403], true)
            ? 'liste des employés refusée (droits du compte de test)' : 'aucun employé lisible pour ce magasin';
        return $r;
    }

    // 2. la création, dans l'ordre, chaque élément relu ; $faits garde de quoi tout défaire à l'envers, et le relire
    $faits = [];
    $st = '/operational-framework/structure';
    $creer = static function (string $quoi, string $chemin, array $corps, string $defaire, array $verif) use ($appel, $reussi, $liste, &$faits, &$r): int {
        $x = $appel($quoi, 'POST', $chemin, $corps);
        if (!$reussi($x)) { $r['raison'] = 'création refusée : ' . $quoi; return 0; }
        $id = vtId($x['data']);
        $deja = '';
        if ($id === 0 && ($verif[0] ?? '') === 'liste' && isset($corps['name'])) {
            // 201 sans identifiant : un élément du même nom, laissé par un essai précédent, est repris (et supprimé à la fin)
            $l = $liste('recherche par nom : ' . $quoi, (string) $verif[1]);
            $id = $l === null ? 0 : vtEssaiParNom($l, (string) $corps['name']);
            if ($id > 0) { $r['etapes'][] = [$quoi . ' : déjà présente sous ce nom, reprise (n° ' . $id . ')', 'GET', (string) $verif[1], 200]; }
            else { $deja = $l === null ? ' ; liste illisible' : ' ; aucun élément de ce nom à la relecture'; }
        }
        if ($id === 0) {
            // créé peut-être, mais introuvable : impossible de le supprimer, il peut rester dans l'environnement de test
            $r['etapes'][] = [$quoi . ' : créé, identifiant illisible', 'POST', $chemin, (int) $x['code']];
            $r['nettoye'] = false;
            $r['raison'] = 'création sans identifiant : ' . $quoi . ' (HTTP ' . (int) $x['code'] . ' ; ' . vtFormeReponse($x['data']) . ')' . $deja;
            $r['reponses'][$quoi] = $x['data'];   // la réponse entière, au rapport privé seulement
            return 0;
        }
        $faits[] = [$quoi, str_replace('{id}', (string) $id, $defaire), $id, $verif];
        return $id;
    };
    $confirme = static function (string $quoi, ?array $l, int $id, array $cles = ['id']) use (&$r): ?array {
        $e = $l === null ? null : vtElement($l, $id, $cles);
        if ($e === null) { $r['raison'] = $quoi . ' : ' . ($l === null ? 'relecture refusée' : 'absent à la relecture'); }
        return $e;
    };
    try {
        $sec = $cat = $sub = $tache = $cl = 0;
        $enPlace = false;
        do {
            if (!($sec = $creer('section', $st . '/sections', ['name' => VT_STRUCTURE, 'description' => VT_DESCRIPTION], $st . '/sections/{id}', ['liste', $st . '/sections', ['id']]))) { break; }
            if (!$confirme('section', $liste('relecture : section', $st . '/sections'), $sec)) { break; }
            if (!($cat = $creer('catégorie', $st . '/sections/' . $sec . '/categories', ['section_id' => $sec, 'name' => VT_STRUCTURE, 'description' => VT_DESCRIPTION], $st . '/categories/{id}', ['liste', $st . '/categories', ['id']]))) { break; }
            if (!$confirme('catégorie', $liste('relecture : catégorie', $st . '/categories'), $cat)) { break; }
            if (!($sub = $creer('sous-catégorie', $st . '/categories/' . $cat . '/subcategories', ['category_id' => $cat, 'name' => VT_STRUCTURE, 'description' => VT_DESCRIPTION], $st . '/subcategories/{id}',
                ['liste', $st . '/categories/' . $cat . '/subcategories', ['id']]))) { break; }
            if (!$confirme('sous-catégorie', $liste('relecture : sous-catégorie', $st . '/categories/' . $cat . '/subcategories'), $sub)) { break; }
            if (!($tache = $creer('tâche', '/tasks', [
                'subcategory_id' => $sub, 'name' => VT_TACHE, 'description' => 'Essai du lot 2 des visites : à supprimer', 'priority' => 3,
                'frequency' => null, 'is_mandatory' => 0, 'requires_photo' => 1, 'is_active' => 1,
            ], '/tasks/{id}', ['liste', '/tasks', ['id', 'task_id']]))) { break; }
            $t = $confirme('tâche', $liste('relecture : tâche', '/tasks'), $tache, ['id', 'task_id']);
            if ($t === null) { break; }
            if (!in_array($t['frequency'] ?? null, [null, ''], true)) { $r['raison'] = 'tâche relue avec une fréquence : l\'essai ne porte pas sur une tâche sans fréquence'; break; }
            if (!($cl = $creer('checklist', '/operational-framework/checklists', ['name' => VT_CHECKLIST], '/operational-framework/checklists/{id}',
                ['detail', '/operational-framework/checklists/{id}']))) { break; }
            $x = $appel('relecture : checklist', 'GET', '/operational-framework/checklists/' . $cl);
            if (!$reussi($x) || !is_array($x['data'])) { $r['raison'] = 'checklist : absente à la relecture'; break; }
            // Le lien rend son propre numéro (pas celui de la tâche) ; un 201 avec inserted_id 0 est un échec. Il se défait par
            // le numéro de la tâche, avant la checklist.
            $x = $appel('tâche dans la checklist', 'POST', '/operational-framework/checklists/' . $cl . '/tasks', ['task_id' => $tache, 'note' => 'essai']);
            if (!$reussi($x)) { $r['raison'] = 'création refusée : tâche dans la checklist'; break; }
            $faits[] = ['tâche dans la checklist', '/operational-framework/checklists/' . $cl . '/tasks/' . $tache, $tache,
                ['liste', '/operational-framework/checklists/' . $cl . '/tasks', ['task_id']]];
            if (vtId($x['data']) <= 0) { $r['raison'] = 'tâche dans la checklist : TF Buddy n\'a pas rendu de lien (inserted_id 0)'; break; }
            if (!$confirme('tâche dans la checklist', $liste('relecture : tâche dans la checklist', '/operational-framework/checklists/' . $cl . '/tasks'), $tache, ['task_id'])) { break; }
            $enPlace = true;
        } while (false);

        // 3. la lecture, si tout est en place et relu ; le numéro de la tâche seul fait foi
        if ($enPlace) {
            $conclu = true;
            $jour = date('Y-m-d');
            foreach ($emps as $e) {
                $x = $appel('tâches de l\'employé', 'GET', '/employees/' . $e . '/tasks');
                if (!$reussi($x) || !is_array($x['data'])) { $conclu = false; $r['raison'] = 'tâches d\'un employé illisibles'; continue; }
                if (vtContient($x['data'], $tache)) { $r['visibleEmployes'] = true; }
            }
            $x = $appel('tâches du magasin (consultant)', 'GET', '/consultant/shops/' . $s . '/tasks');
            if ($reussi($x) && vtContient($x['data'], $tache)) { $r['visibleConsultant'] = true; }
            $x = $appel('checklists du magasin (consultant)', 'GET', '/consultant/shops/' . $s . '/checklists?date=' . $jour);
            if ($reussi($x) && is_array($x['data'])
                && (vtElement(PanelApi::liste($x['data']), $cl, ['id', 'checklist_id']) !== null || vtContient($x['data'], $tache, ['task_id']))) { $r['visibleConsultant'] = true; }
            $x = $appel('employés éligibles', 'GET', '/shops/' . $s . '/tasks/' . $tache . '/eligible-employees?date=' . $jour);
            // Le contrat : {task_id, date, employees: [...]}.
            if ($reussi($x)) {
                $d = is_array($x['data']) ? $x['data'] : [];
                $r['eligibles'] = count(is_array($d['employees'] ?? null) ? array_filter($d['employees'], 'is_array') : PanelApi::liste($d));
            }
            $r['ok'] = $conclu;
            if ($conclu) { $r['raison'] = null; }
            // Une liste partielle (les seuls employés évalués) peut montrer la tâche visible, jamais prouver qu'elle ne l'est
            // pas : l'employé qui la verrait peut ne pas y être.
            if ($conclu && !$r['visibleEmployes'] && str_starts_with((string) $r['employesSource'], 'evaluation')) {
                $r['ok'] = false;
                $r['raison'] = VT_LISTE_PARTIELLE;
            }
        }

    } finally {
        // 4. le nettoyage, à l'envers ; chaque suppression relue ; un refus est noté, le reste est tenté quand même
        foreach (array_reverse($faits) as [$quoi, $chemin, $id, $verif]) {
            $x = $appel('suppression : ' . $quoi, 'DELETE', $chemin);
            if (!vtSupprime($x) && $reussi($x)) {
                $r['etapes'][] = ['suppression : ' . $quoi . ' — rien supprimé (message « ' . mb_substr(is_scalar($x['data']['message'] ?? null) ? (string) $x['data']['message'] : '', 0, 10) . ' »)', 'DELETE', $chemin, (int) $x['code']];
            }
            if ($verif[0] === 'detail') {
                // GET …/checklists/{id} : 404 quand elle n'existe plus.
                $y = $appel('relecture : ' . $quoi . ' supprimée ?', 'GET', str_replace('{id}', (string) $id, $verif[1]));
                $parti = (int) $y['code'] === 404;
            } else {
                $l = $liste('relecture : ' . $quoi . ' supprimée ?', $verif[1]);
                $parti = $l !== null && vtElement($l, $id, $verif[2]) === null;
            }
            if (!$parti) {
                $r['nettoye'] = false;
                $r['etapes'][] = ['suppression : ' . $quoi . ' — encore là à la relecture (ou relecture refusée)', 'GET', $verif[0] === 'detail' ? str_replace('{id}', (string) $id, $verif[1]) : $verif[1], 0];
            }
        }
    }
    return $r;
}

/** Le code de sortie d'un essai : 0 invisible pour les employés (conclu), 3 visible (arrêt du lot), 2 rien de conclu. */
/**
 * Un lecteur GET de l'environnement de test avec un compte administrateur : connexion POST /admin/auth/login (repli
 * /admin/authenticate), puis GET seulement. Le jeton reste dans la fermeture : ni réglage, ni cache, ni écriture.
 * Rend fn(string $chemin): array{code:int, data:mixed}.
 */
function vtAdminLecteur(string $base, string $phone, string $password, ?Closure $http = null): Closure
{
    $base = rtrim($base, '/');
    $http ??= static function (string $m, string $url, ?array $corps, ?string $jeton): array {
        $ch = curl_init($url);
        $h = ['Accept: application/json'];
        if ($corps !== null) { $h[] = 'Content-Type: application/json'; }
        if ($jeton !== null) { $h[] = 'Authorization: Bearer ' . $jeton; }
        curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $m, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h,
            CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 6]);
        if ($corps !== null) { curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps, JSON_UNESCAPED_UNICODE)); }
        $brut = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['code' => $brut === false ? 0 : $code, 'data' => $brut === false ? null : json_decode((string) $brut, true)];
    };
    $jeton = null;
    return static function (string $chemin) use ($base, $phone, $password, $http, &$jeton): array {
        if ($jeton === null) {
            $x = $http('POST', $base . '/admin/auth/login', ['phone' => $phone, 'password' => $password], null);
            if (in_array($x['code'], [404, 405], true)) { $x = $http('POST', $base . '/admin/authenticate', ['login' => $phone, 'password' => $password], null); }
            $d = is_array($x['data']) ? $x['data'] : [];
            foreach ([$d['access_token'] ?? null, $d['token'] ?? null, $d['data']['access_token'] ?? null, $d['data']['token'] ?? null] as $c) {
                if (is_string($c) && $c !== '') { $jeton = $c; break; }
            }
            if ($jeton === null) { return ['code' => $x['code'] >= 200 && $x['code'] < 300 ? 401 : (int) $x['code'], 'data' => null]; }
        }
        return $http('GET', $base . $chemin, null, $jeton);
    };
}

function vtSortie(array $r): int
{
    return empty($r['ok']) ? 2 : (!empty($r['visibleEmployes']) ? 3 : 0);
}

/** Le nom du réglage qui ouvre les écritures du cockpit dans TF Buddy (consultant/src/visites_tfb.php, VT_OUVERT_REGLAGE). */
const VT_PORTE_REGLAGE = 'visitesTfbOuvert';

/**
 * Ce que la porte pose dans le réglage VT_PORTE_REGLAGE, ou null : seule une sortie 0 (essai conclu, invisible pour les
 * employés) ouvre. {le : date et heure, base : le nom d'hôte de l'environnement de test seul, resume : un texte court, sans
 * identifiant}.
 */
function vtPorteOuverture(int $sortie, string $base, array $r, ?string $le = null): ?array
{
    if ($sortie !== 0 || vtSortie($r) !== 0) { return null; }
    $hote = strtolower((string) parse_url($base, PHP_URL_HOST));
    if ($hote === '') { return null; }
    return ['le' => $le ?? date('Y-m-d H:i:s'), 'base' => $hote,
        'resume' => 'Essai conclu : invisible pour les employés ; visible du consultant : ' . (!empty($r['visibleConsultant']) ? 'oui' : 'non')
            . ' ; tout supprimé : ' . (!empty($r['nettoye']) ? 'oui' : 'non') . '.'];
}

/**
 * Pose le réglage par $ecrire (en ligne : settingEcrire, l'écrivain des réglages du cockpit) quand l'essai a conclu
 * « invisible » ; toute autre issue n'écrit rien (un réglage déjà posé reste tel quel). Rend la ligne à dire, ou null.
 * Une base du cockpit injoignable se dit sur une ligne ; le code de sortie de l'essai n'en change pas.
 */
function vtPorteEnregistrer(int $sortie, string $base, array $r, callable $ecrire): ?string
{
    $v = vtPorteOuverture($sortie, $base, $r);
    if ($v === null) { return null; }
    try {
        $ecrire(VT_PORTE_REGLAGE, $v);
    } catch (Throwable $e) {
        return 'Base du cockpit injoignable : les écritures dans TF Buddy restent fermées (' . VT_PORTE_REGLAGE . ' non posé).';
    }
    return 'Écritures dans TF Buddy ouvertes (' . VT_PORTE_REGLAGE . ', ' . $v['le'] . ').';
}

/** La base de test telle qu'elle s'imprime : l'hôte seul (les journaux des Actions sont publics), jamais l'adresse entière. */
function vtBaseAffichee(string $base): string
{
    return (string) (parse_url($base, PHP_URL_HOST) ?: 'adresse illisible');
}

if (defined('VT_TEST')) { return; }

/* ───────────── exécution ───────────── */

$racine = dirname(__DIR__, 2);
$rapportFichier = null; $prefixe = null; $shop = null;
foreach (array_slice($argv, 1) as $a) {
    if (str_starts_with($a, '--racine=')) { $racine = rtrim(substr($a, 9), '/'); }
    if (str_starts_with($a, '--rapport=')) { $rapportFichier = substr($a, 10); }
    if (str_starts_with($a, '--cles=')) { $prefixe = substr($a, 7); }
    if (str_starts_with($a, '--shop=') && ctype_digit(substr($a, 7)) && (int) substr($a, 7) > 0) { $shop = (int) substr($a, 7); }
}

if (!class_exists('Db', false)) { require $racine . '/shared/src/Db.php'; }
require_once $racine . '/shared/src/erp_cles.php';
if (!function_exists('setting')) { require $racine . '/shared/src/endpoints.php'; }
if (!class_exists('PanelApi', false)) { require $racine . '/shared/src/panel_api.php'; }
set_time_limit(0);

$dire = static function (string $m): void { fwrite(STDOUT, $m . "\n"); };
$rapport = ['debut' => date('c')];
$finir = static function (int $code) use (&$rapport, $rapportFichier, $dire): never {
    $rapport['fin'] = date('c');
    $rapport['sortie'] = $code;
    if ($rapportFichier !== null) {
        @file_put_contents($rapportFichier, json_encode($rapport, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $dire('rapport : ' . $rapportFichier);
    }
    exit($code);
};

[$cBase, $cPhone, $cPass] = vtNomsCles($prefixe);
$compte = ['base' => erpCle($cBase), 'phone' => erpCle($cPhone), 'password' => erpCle($cPass)];
if (in_array('', $compte, true)) {
    $dire('Compte de test de TF Buddy incomplet : clés attendues ' . $cBase . ', ' . $cPhone . ', ' . $cPass . ' (au moins une est vide ou absente).');
    $cand = vtCandidates(erpClesInventaire());
    $dire($cand ? 'Clés dont le nom évoque un compte de test (noms seuls) : ' . implode(', ', $cand) . ' — relancer avec « cles » = le préfixe voulu.' : 'Aucune clé dont le nom contienne « test » ou « tfbuddy ».');
    $finir(2);
}
$production = PanelApi::config()['base'];
if (!vtBaseSure($compte['base'], $production)) {
    $dire('La base de test est invalide ou est celle de production : rien n\'est lu ni écrit.');
    $finir(2);
}
$dire('Base de test : ' . vtBaseAffichee((string) $compte['base']));

// Le compte admin du cockpit, s'il est recopié pour l'environnement de test ({préfixe}admin_phone, …_password) : il ne
// sert qu'à lire GET /shops/{id}/employees, refusé au consultant ; son jeton reste en mémoire (aucun cache, rien d'écrit).
$admin = ['phone' => erpCle(($prefixe ?: VT_PREFIXE) . 'admin_phone'), 'password' => erpCle(($prefixe ?: VT_PREFIXE) . 'admin_password')];
$adminLire = in_array('', $admin, true) ? null : vtAdminLecteur((string) $compte['base'], $admin['phone'], $admin['password']);
$dire('compte admin pour la liste des employés : ' . ($adminLire === null ? 'absent' : 'présent'));
$r = vtEssaiTest($compte, $shop, $adminLire);
$rapport['base'] = $compte['base'];
$rapport['resultat'] = $r;
$dire('magasin : ' . ($r['magasin'] ?? 'aucun') . ' · appels : ' . count($r['etapes']));
foreach ($r['etapes'] as [$quoi, $m, $ch, $code]) { if (($code < 200 || $code >= 300) && !($code === 404 && str_starts_with($quoi, 'relecture'))) { $dire('  refus ' . $code . ' : ' . $quoi); } }
if (!$r['ok'] && $r['raison'] !== null) { $dire(str_contains($r['raison'], 'rien de conclu') ? $r['raison'] : 'rien de conclu : ' . $r['raison']); }
if ($r['employesSource'] !== null && str_starts_with($r['employesSource'], 'evaluation')) { $dire('employés lus : les seuls employés déjà évalués (GET /shops/{id}/employees refusé au compte de test)'); }
$dire('conclu : ' . ($r['ok'] ? 'oui' : 'non') . ' · visible des employés : ' . ($r['visibleEmployes'] ? 'OUI' : 'non')
    . ' · visible du consultant : ' . ($r['visibleConsultant'] ? 'oui' : 'non') . ' · tout supprimé : ' . ($r['nettoye'] ? 'oui' : 'NON'));
if (!$r['nettoye']) { $dire('Attention : des éléments d\'essai restent dans l\'environnement de test (détail dans le rapport).'); }
$sortie = vtSortie($r);
// La porte : « invisible » (sortie 0) ouvre les écritures du cockpit dans TF Buddy ; toute autre issue n'écrit rien.
$ligne = vtPorteEnregistrer($sortie, $compte['base'], $r, static function (string $cle, array $valeur): void { settingEcrire($cle, $valeur); });
if ($ligne !== null) { $dire($ligne); }
$finir($sortie);
