<?php
declare(strict_types=1);

/*
 * Le banc : TF Buddy simulé pour Mon équipe › Nouvelle personne, désactiver, réactiver, et Tâches › en retard (03/12/2026,
 * module 8 du transfert ; panel/src/personnel_tfb.php). Les PERSONNES SONT FICTIVES (noms inventés, téléphones en 0000).
 * Il garde ses écritures (banc-personnel.json) ; GET /banc/personnel-raz le remet à zéro. Comme TF Buddy : créer,
 * désactiver, réactiver et le rappel des tâches demandent le compte du magasin ; le PIN n'est jamais noté (le banc vérifie
 * seulement qu'il est arrivé, sur 4 chiffres).
 * Les postes portent un secteur ; les produits du banc (produits-gosselies.json) reçoivent le secteur de leur catégorie,
 * pour que la carte de Mon équipe se calcule.
 * Le téléphone, le PIN et les notes (04/12/2026, reprise de l'audit E) : `phone_e164` comme TF Buddy (vide pour un numéro
 * qu'il n'a pas reconnu : Noah Peeters, Léa Renard), `pin_set` ; `PATCH /employees/{id}` {pin} ou {phone, phone_country}
 * (le compte du magasin) recalcule `phone_e164` ; le planning des 14 derniers jours (`/shops/3/schedule?date=`, services
 * FICTIFS), les notes (`/employees/{id}/evaluations`, `evaluation-summary`, `POST /schedule/{id}/evaluation` : tout jeton,
 * comme l'upsert que le cockpit envoie ; `DELETE /evaluations/{id}` : le compte du magasin seul).
 * Les écritures du planning et des postes (04/12/2026, audit fonctionnel, 7, Différent 2) : `POST /schedule`,
 * `PATCH|DELETE /schedule/{id}`, `PUT /employees/{id}/workstations`, et les champs de la fiche (`PATCH /employees/{id}`) :
 * le compte du magasin seul, comme les autres écritures du banc ; le planning relu les reprend.
 */

const BANC_PST_SECTEURS = [13000 => [1, 'Boulangerie'], 16100 => [1, 'Boulangerie'], 15300 => [2, 'Pâtisserie'], 81125 => [2, 'Pâtisserie'],
    23000 => [3, 'Sandwicherie'], 21300 => [3, 'Sandwicherie'], 14100 => [4, 'Traiteur'], 21100 => [4, 'Traiteur'], 21200 => [4, 'Traiteur']];

/* Les postes de carrière de l'app employés et leurs niveaux (FICTIFS ; 04/12/2026, lot 4 : `GET /positions?app_type=EMPLOYEE
 * &include=levels`, `GET /position-levels?include=competencies,requirements`, `PUT|DELETE /employees/{id}/positions`). */
const BANC_PST_POSTES = [1 => ['Boulanger·ère', [101 => 'Débutant', 102 => 'Confirmé', 103 => 'Chef de fournil']], 2 => ['Pâtissier·ère', [201 => 'Débutant', 202 => 'Confirmé']],
    3 => ['Vendeur·se', [301 => 'Débutant', 302 => 'Confirmé', 303 => 'Responsable de comptoir']], 4 => ['Préparateur·rice', [401 => 'Débutant', 402 => 'Confirmé']]];
/** compétence => [nom, section, id de section] */
const BANC_PST_COMPETENCES = [301 => ['Lavage des mains et tenue', 'Hygiène', 1], 302 => ['Relevé des températures', 'Hygiène', 1], 303 => ['Nettoyage du laboratoire', 'Hygiène', 1],
    311 => ['Pâte feuilletée', 'Fabrication', 2], 312 => ['Entremets', 'Fabrication', 2], 321 => ['Pétrissage et pointage', 'Fabrication', 2], 322 => ['Conduite du four', 'Fabrication', 2],
    331 => ['Encaissement et caisse', 'Vente', 3], 332 => ['Conseil au client', 'Vente', 3], 333 => ['Mise en place de la vitrine', 'Vente', 3], 334 => ['Commandes des clients pro', 'Vente', 3]];
/** niveau => [compétences demandées, exigences] */
const BANC_PST_NIVEAUX = [101 => [[301, 321], []], 102 => [[301, 302, 321, 322], ['6 mois au fournil']], 103 => [[301, 302, 303, 321, 322], ['2 ans au fournil', 'Formation HACCP']],
    201 => [[301, 311], []], 202 => [[301, 302, 311, 312], ['6 mois en pâtisserie']], 301 => [[301, 331], []], 302 => [[301, 331, 332, 333], ['3 mois au comptoir']],
    303 => [[301, 302, 331, 332, 333, 334], ['1 an au comptoir', 'Ouvrir et fermer le magasin']], 401 => [[301], []], 402 => [[301, 302, 303], ['Formation HACCP']]];
/** Le poste attribué d'une personne FICTIVE, à la forme de TF Buddy (EmployeePosition) ; le Gérant n'en a pas. */
function bancPstPositionDe(string $fn, int $id): array
{
    $p = ['Boulanger' => [1, 102], 'Pâtissière' => [2, 202], 'Vendeuse' => [3, $id === 63 ? 302 : 301], 'Préparateur' => [4, 401], 'Plongeur' => [4, 401]][$fn] ?? null;
    if ($p === null) { return [['name' => $fn]]; }
    return [bancPstPosition($p[0], $p[1])];
}
function bancPstPosition(int $pos, ?int $niv): array
{
    $L = BANC_PST_POSTES[$pos][1]; $o = $niv !== null ? array_search($niv, array_keys($L), true) : false;
    return ['id' => $pos, 'name' => BANC_PST_POSTES[$pos][0], 'description' => null, 'level_id' => $niv, 'level_name' => $niv !== null ? $L[$niv] : null, 'level_description' => null, 'level_order' => $o === false ? null : $o + 1];
}

function bancPstFichier(): string { return sys_get_temp_dir() . '/banc-personnel.json'; }
function bancPstDepart(): array
{
    $ws = [[11, 'Boulanger', 1], [12, 'Pâtissier', 2], [13, 'Sandwichs', 3], [14, 'Traiteur', 4], [21, 'Vente comptoir', null], [22, 'Caisse', null], [23, 'Plonge et nettoyage', null], [24, 'Livraison', null]];
    $W = []; foreach ($ws as [$id, $n, $s]) { $W[$id] = ['id' => $id, 'name' => $n, 'sector_id' => $s, 'active' => 1]; }
    $p = static fn (int $id, string $pre, string $nom, array $postes, string $fn, string $ct, float $taux, int $sd = 0, string $role = 'employee') => ['id' => $id, 'id_shop' => 3,
        'name' => $pre, 'surname' => $nom, 'display_name' => $pre . ' ' . mb_substr($nom, 0, 1) . '.', 'phone' => '+3247000' . str_pad((string) $id, 4, '0', STR_PAD_LEFT), 'phone_country' => 'BE',
        'phone_e164' => in_array($id, [64, 65], true) ? null : '+3247000' . str_pad((string) $id, 4, '0', STR_PAD_LEFT),
        'lang_code' => 'fr', 'employment_type' => $ct, 'franchise_role' => $role, 'money_per_hour' => $taux, 'soft_delete' => $sd, 'active' => $sd ? 0 : 1, 'pin_set' => $id !== 65, 'login_ready' => !$sd,
        'workstations' => array_map(static fn ($w) => ['id' => $w, 'name' => $W[$w]['name']], $postes), 'positions' => bancPstPositionDe($fn, $id)];
    $E = [
        $p(57, 'Hugo', 'Simon', [11, 21], 'Gérant', 'employment_contract', 0, 0, 'franchisee'),
        $p(61, 'Camille', 'Dubois', [12], 'Pâtissière', 'employment_contract', 15.8),
        $p(62, 'Lucas', 'Lambert', [11], 'Boulanger', 'employment_contract', 16.2),
        $p(63, 'Emma', 'Lefèvre', [21, 22], 'Vendeuse', 'employment_contract', 14.6),
        $p(64, 'Noah', 'Peeters', [13, 14], 'Préparateur', 'temporary_work', 14.9),
        $p(65, 'Léa', 'Renard', [21], 'Vendeuse', 'internship', 0),
        $p(66, 'Inès', 'Moreau', [21], 'Vendeuse', 'employment_contract', 14.6, 1),
        $p(67, 'Tom', 'Wauters', [23], 'Plongeur', 'civil_law_contract', 13.9, 1),
    ];
    $E[4]['phone'] = '0470 00 64'; $E[4]['phone_country'] = '';   // Noah : un numéro court, sans pays (TF Buddy ne l'a pas reconnu)
    $E[5]['phone'] = '0470000065'; $E[5]['phone_country'] = '';    // Léa : un numéro local sans pays, et pas de PIN
    $A = []; foreach ($E as $e) { $A[$e['id']] = $e; }
    // Des notes FICTIVES sur les services passés (le planning simulé : bancPstServices).
    $ev = []; $n = 501;
    foreach ([[61, 2, 5, 'Vitrine impeccable'], [61, 5, 4, ''], [62, 3, 4, ''], [63, 1, 5, 'Très bon accueil'], [63, 4, 3, 'Retard de 10 min'], [64, 2, 4, '']] as [$e, $j, $r, $mot]) {
        $d = date('Y-m-d', strtotime('-' . $j . ' days')); $s = bancPstService($e, $d);
        if ($s === null) { continue; }
        $ev[$n] = ['id' => $n, 'id_employee' => $e, 'id_schedule' => $s['id'], 'rating' => $r, 'note' => $mot !== '' ? $mot : null, 'evaluated_by' => 57, 'evaluated_date' => $d,
            'work_date' => $d, 'start_hour' => $s['start_hour'], 'end_hour' => $s['end_hour'], 'created_at' => $d . ' 19:00:00'];
        $n++;
    }
    // Les compétences acquises (FICTIVES ; 04/12/2026, lot 4 : postes et niveaux).
    foreach ([61 => [301, 302, 303, 311], 62 => [301, 302, 321], 63 => [301, 331, 332, 302], 64 => [301], 65 => [331]] as $e => $C) {
        $A[$e]['competencies'] = array_map(static fn ($c) => ['id' => $c, 'name' => BANC_PST_COMPETENCES[$c][0], 'section_id' => BANC_PST_COMPETENCES[$c][2]], $C);
    }
    return ['ws' => $W, 'emp' => $A, 'suivant' => 70, 'ev' => $ev, 'evSuivant' => $n, 'ecrit' => []];
}
function bancPstEtat(?array $E = null): array
{
    if ($E !== null) { file_put_contents(bancPstFichier(), json_encode($E, JSON_UNESCAPED_UNICODE)); return $E; }
    $x = is_file(bancPstFichier()) ? json_decode((string) file_get_contents(bancPstFichier()), true) : null;
    return is_array($x) && isset($x['emp']) ? $x : bancPstEtat(bancPstDepart());
}

/** Le service FICTIF d'une personne un jour (le planning du banc : chaque active travaille, sauf un jour sur sept). */
function bancPstService(int $e, string $d): ?array
{
    $h = [57 => ['06:00', '14:00'], 61 => ['06:30', '14:30'], 62 => ['05:00', '12:00'], 63 => ['13:00', '19:00'], 64 => ['10:00', '16:00'], 65 => ['14:00', '19:00']][$e] ?? null;
    $dow = (int) date('N', strtotime($d));
    if ($h === null || ($dow + $e) % 7 === 0) { return null; }
    return ['id' => (int) (date('ymd', strtotime($d)) . substr((string) $e, -2)), 'id_employee' => $e, 'id_shop' => 3, 'work_date' => $d, 'start_hour' => $h[0] . ':00', 'end_hour' => $h[1] . ':00'];
}

/** Le numéro au format international que TF Buddy en tire (`phone_e164`), ou null. */
function bancPstE164(string $tel, string $pays): ?string
{
    $c = preg_replace('/\D/', '', $tel);
    if (str_starts_with(trim($tel), '+')) { return strlen($c) >= 8 && strlen($c) <= 15 ? '+' . $c : null; }
    $ind = ['BE' => '32', 'FR' => '33', 'NL' => '31', 'LU' => '352', 'DE' => '49', 'PL' => '48', 'IT' => '39', 'GB' => '44'][strtoupper($pays)] ?? null;
    if ($ind === null || strlen($c) < 8) { return null; }
    return '+' . $ind . ltrim($c, '0');
}

/** Le rappel des tâches en retard (forme de `GET /shops/{id}/task-reminders`). */
function bancPstRappel(): array
{
    $z = new DateTimeZone('Europe/Brussels'); $n = new DateTimeImmutable('now', $z);
    $t = static fn (int $id, string $nom, string $h) => ['task_id' => $id, 'name' => $nom, 'due_at' => $n->modify($h)->format(DATE_ATOM), 'status' => 'TODO'];
    $L = [$t(901, 'Relevé des températures des frigos', '-2 hours'), $t(902, 'Nettoyage de la trancheuse', '-50 minutes'), $t(903, 'Contrôle des dates (DLC) du comptoir', '-3 hours 20 minutes')];
    return ['shop_id' => 3, 'overdue_count' => count($L), 'tasks' => $L, 'valid_until' => $n->modify('+5 minutes')->format(DATE_ATOM), 'timezone' => 'Europe/Brussels'];
}

/** Le TF Buddy simulé de l'équipe : [code, corps] ou null si la route n'est pas la sienne. */
function bancPersonnel(string $m, string $chem, array $Q, $b, bool $magasin): ?array
{
    if ($m === 'GET' && $chem === '/shops/3/products/available' && function_exists('bancProduits')) {
        // Les produits du banc, avec le secteur de leur catégorie (la carte de Mon équipe).
        $r = bancProduits($m, $chem, $Q, $b, $magasin);
        if (is_array($r) && is_array($r[1] ?? null)) {
            foreach ($r[1] as &$x) { $s = BANC_PST_SECTEURS[(int) ($x['id_category'] ?? 0)] ?? null; $x['sector_id'] = $s[0] ?? null; $x['sector_name'] = $s[1] ?? null; }
            unset($x);
        }
        return $r;
    }
    if (!preg_match('#^/(operational-framework/workstations$|employees(/\d+)?$|employees/\d+/evaluations$|evaluations/\d+$|schedule/\d+/evaluation$|schedule(/\d+)?$|employees/\d+/workstations$|shops/3/(employees|task-reminders|schedule|employees/evaluation-summary)$|positions$|position-levels$|employees/\d+/positions(/\d+)?$)#', $chem)) { return null; }
    $E = bancPstEtat();
    // Les postes de carrière et leurs niveaux (04/12/2026, lot 4) : lus par tout jeton ; attribuer, retirer : le compte du magasin.
    if ($m === 'GET' && $chem === '/positions') {
        $L = [];
        foreach (BANC_PST_POSTES as $id => [$n, $nv]) {
            $x = ['id' => $id, 'app_type' => 'EMPLOYEE', 'name' => $n, 'description' => null];
            if (str_contains((string) ($Q['include'] ?? ''), 'levels')) { $o = 0; $x['levels'] = array_map(static function ($k, $v) use ($id, &$o) { $o++; return ['id' => $k, 'position_id' => $id, 'level_order' => $o, 'name' => $v]; }, array_keys($nv), $nv); }
            $L[] = $x;
        }
        return [200, ['success' => true, 'data' => $L]];
    }
    if ($m === 'GET' && $chem === '/position-levels') {
        $L = [];
        foreach (BANC_PST_NIVEAUX as $k => [$C, $X]) {
            $pos = intdiv($k, 100);
            $L[] = ['id' => $k, 'position_id' => $pos, 'name' => BANC_PST_POSTES[$pos][1][$k],
                'competencies' => array_map(static fn ($c) => ['id' => $c, 'level_id' => $k, 'name' => BANC_PST_COMPETENCES[$c][0], 'section_name' => BANC_PST_COMPETENCES[$c][1]], $C),
                'requirements' => array_map(static fn ($i, $t) => ['id' => $k * 10 + $i, 'level_id' => $k, 'type' => 'text', 'name' => $t, 'description' => null], array_keys($X), $X)];
        }
        return [200, ['success' => true, 'data' => $L]];
    }
    if (preg_match('#^/employees/(\d+)/positions(?:/(\d+))?$#', $chem, $x) && in_array($m, ['PUT', 'DELETE'], true)) {
        if (!$magasin) { return [403, ['success' => false, 'error' => 'FORBIDDEN']]; }
        $e = (int) $x[1];
        if (!isset($E['emp'][$e])) { return [404, ['success' => false, 'error' => 'EMPLOYEE_NOT_FOUND']]; }
        $P = array_values(array_filter((array) $E['emp'][$e]['positions'], static fn ($p) => (int) ($p['id'] ?? 0) > 0));
        if ($m === 'PUT') {
            $pos = (int) (is_array($b) ? ($b['position_id'] ?? 0) : 0); $niv = is_array($b) && isset($b['level_id']) ? (int) $b['level_id'] : null;
            if (!isset(BANC_PST_POSTES[$pos]) || ($niv !== null && !isset(BANC_PST_POSTES[$pos][1][$niv]))) { return [422, ['success' => false, 'error' => 'VALIDATION_ERROR']]; }
            $P = array_values(array_filter($P, static fn ($p) => (int) $p['id'] !== $pos)); $P[] = bancPstPosition($pos, $niv);
        } else {
            $P = array_values(array_filter($P, static fn ($p) => (int) $p['id'] !== (int) ($x[2] ?? 0)));
        }
        $E['emp'][$e]['positions'] = $P;
        $E['ecrit'][] = [$m, $chem, $b];
        bancPstEtat($E);
        return [204, null];
    }
    $E['ev'] ??= [];
    $E['sch'] ??= ['ajouts' => [], 'modifs' => [], 'retraits' => [], 'suivant' => 900000001];
    // Le planning et les notes (04/12/2026) ; les services ajoutés, modifiés, retirés au banc s'y retrouvent.
    if ($m === 'GET' && $chem === '/shops/3/schedule') {
        $d = (string) ($Q['date'] ?? date('Y-m-d'));
        $L = [];
        $nom = static fn (array $e) => ['name' => $e['name'], 'surname' => $e['surname'], 'display_name' => $e['display_name']];
        foreach ($E['emp'] as $e) {
            if ($e['soft_delete'] || ($s = bancPstService((int) $e['id'], $d)) === null || isset($E['sch']['retraits'][$s['id']])) { continue; }
            $L[] = array_merge($s, $E['sch']['modifs'][$s['id']] ?? []) + $nom($e);
        }
        foreach ($E['sch']['ajouts'] as $s) { if ($s['work_date'] === $d && isset($E['emp'][$s['id_employee']])) { $L[] = $s + $nom($E['emp'][$s['id_employee']]); } }
        return [200, ['data' => $L]];
    }
    if (($m === 'POST' && $chem === '/schedule') || (in_array($m, ['PATCH', 'DELETE'], true) && preg_match('#^/schedule/(\d+)$#', $chem, $x))) {
        if (!$magasin) { return [403, ['status' => 'error', 'description' => 'FORBIDDEN', 'errors' => []]]; }
        $b = is_array($b) ? $b : [];
        $hh = static fn ($h) => is_string($h) && preg_match('/^([01]\d|2[0-3]):[0-5]\d:[0-5]\d$/', $h);
        if ($m === 'POST') {
            $e = (int) ($b['id_employee'] ?? 0);
            if (!isset($E['emp'][$e]) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($b['work_date'] ?? '')) || !$hh($b['start_hour'] ?? null) || !$hh($b['end_hour'] ?? null)) {
                return [422, ['status' => 'error', 'description' => 'VALIDATION_ERROR', 'errors' => []]];
            }
            $id = $E['sch']['suivant']++;
            $E['sch']['ajouts'][$id] = ['id' => $id, 'id_employee' => $e, 'id_shop' => 3, 'work_date' => $b['work_date'], 'start_hour' => $b['start_hour'], 'end_hour' => $b['end_hour']];
            $r = [201, ['success' => true, 'data' => ['id_schedule' => $id]]];
        } else {
            $id = (int) $x[1];
            $base = (int) substr((string) $id, -2); $jour = DateTimeImmutable::createFromFormat('ymd', substr((string) $id, 0, 6));
            $connu = isset($E['sch']['ajouts'][$id]) || (!isset($E['sch']['retraits'][$id]) && $jour && ($s = bancPstService($base, $jour->format('Y-m-d'))) !== null && $s['id'] === $id);
            if (!$connu) { return [404, ['status' => 'error', 'description' => 'SCHEDULE_NOT_FOUND', 'errors' => []]]; }
            if ($m === 'DELETE') {
                if (isset($E['sch']['ajouts'][$id])) { unset($E['sch']['ajouts'][$id]); } else { $E['sch']['retraits'][$id] = true; }
            } else {
                if (!$hh($b['start_hour'] ?? null) || !$hh($b['end_hour'] ?? null)) { return [422, ['status' => 'error', 'description' => 'VALIDATION_ERROR', 'errors' => []]]; }
                $h = ['start_hour' => $b['start_hour'], 'end_hour' => $b['end_hour']];
                if (isset($E['sch']['ajouts'][$id])) { $E['sch']['ajouts'][$id] = $h + $E['sch']['ajouts'][$id]; } else { $E['sch']['modifs'][$id] = $h; }
            }
            $r = [200, ['success' => true]];
        }
        $E['ecrit'][] = [$m, $chem, $b ?: null];
        bancPstEtat($E);
        return $r;
    }
    if ($m === 'PUT' && preg_match('#^/employees/(\d+)/workstations$#', $chem, $x)) {
        if (!$magasin) { return [403, ['status' => 'error', 'description' => 'FORBIDDEN', 'errors' => []]]; }
        $e = (int) $x[1];
        if (!isset($E['emp'][$e])) { return [404, ['status' => 'error', 'description' => 'EMPLOYEE_NOT_FOUND']]; }
        $ids = is_array($b) && is_array($b['workstation_ids'] ?? null) ? array_map('intval', $b['workstation_ids']) : null;
        if ($ids === null || array_diff($ids, array_map('intval', array_keys($E['ws']))) !== []) { return [422, ['status' => 'error', 'description' => 'VALIDATION_ERROR']]; }
        $E['emp'][$e]['workstations'] = array_map(static fn ($w) => ['id' => $w, 'name' => $E['ws'][$w]['name'] ?? ''], $ids);
        $E['ecrit'][] = ['PUT', $chem, $b];
        bancPstEtat($E);
        return [200, ['success' => true]];
    }
    if ($m === 'GET' && $chem === '/shops/3/employees/evaluation-summary') {
        $S = [];
        foreach ($E['ev'] as $v) { $S[$v['id_employee']][] = $v; }
        $o = [];
        foreach ($S as $id => $L) { $o[(string) $id] = ['avg_rating' => round(array_sum(array_column($L, 'rating')) / count($L), 2), 'eval_count' => count($L), 'last_eval_date' => max(array_column($L, 'evaluated_date')), 'has_notes' => (bool) array_filter(array_column($L, 'note'))]; }
        return [200, ['success' => true, 'data' => $o]];
    }
    if ($m === 'GET' && preg_match('#^/employees/(\d+)/evaluations$#', $chem, $x)) {
        return [200, ['success' => true, 'data' => array_values(array_filter($E['ev'], static fn ($v) => (int) $v['id_employee'] === (int) $x[1]))]];
    }
    if ($m === 'POST' && preg_match('#^/schedule/(\d+)/evaluation$#', $chem, $x)) {
        $b = is_array($b) ? $b : []; $sv = (int) $x[1];
        $emp = (int) substr((string) $sv, -2); $d = DateTimeImmutable::createFromFormat('ymd', substr((string) $sv, 0, 6));
        $s = $d ? bancPstService($emp, $d->format('Y-m-d')) : null;
        if ($s === null || $s['id'] !== $sv) { return [404, ['success' => false, 'error' => 'SCHEDULE_NOT_FOUND']]; }
        if (!is_int($b['rating'] ?? null) || $b['rating'] < 1 || $b['rating'] > 5) { return [422, ['success' => false, 'error' => 'INVALID_RATING']]; }
        $k = null; foreach ($E['ev'] as $i => $v) { if ((int) $v['id_schedule'] === $sv) { $k = $i; } }
        if ($k === null) { $k = $E['evSuivant']++; $E['ev'][$k] = ['id' => $k, 'id_employee' => $emp, 'id_schedule' => $sv, 'evaluated_by' => 57, 'evaluated_date' => $s['work_date'], 'work_date' => $s['work_date'], 'start_hour' => $s['start_hour'], 'end_hour' => $s['end_hour'], 'created_at' => date('Y-m-d H:i:s')]; }
        $E['ev'][$k]['rating'] = $b['rating']; $E['ev'][$k]['note'] = $b['note'] ?? null;
        $E['ecrit'][] = ['POST', $chem, $b];
        bancPstEtat($E);
        return [200, ['success' => true, 'data' => $E['ev'][$k]]];
    }
    if (preg_match('#^/evaluations/(\d+)$#', $chem, $x) && $m === 'DELETE') {
        if (!$magasin) { return [403, ['success' => false, 'error' => 'FORBIDDEN']]; }
        if (!isset($E['ev'][(int) $x[1]])) { return [404, ['success' => false, 'error' => 'EVALUATION_NOT_FOUND']]; }
        unset($E['ev'][(int) $x[1]]);
        $E['ecrit'][] = ['DELETE', $chem, null];
        bancPstEtat($E);
        return [200, ['success' => true]];
    }
    if (!preg_match('#^/(operational-framework/workstations$|employees(/\d+)?$|shops/3/(employees|task-reminders)$)#', $chem)) { return [404, ['success' => false, 'error' => 'NOT_FOUND']]; }
    if ($m === 'GET' && $chem === '/operational-framework/workstations') { return [200, ['data' => array_values($E['ws'])]]; }
    if ($m === 'GET' && $chem === '/shops/3/employees') { return [200, ['data' => array_values($E['emp'])]]; }
    if ($chem === '/shops/3/task-reminders') {
        if (!$magasin) { return [403, ['status' => 'error', 'description' => 'SHOP_SCOPE_REQUIRED', 'errors' => []]]; }
        return [200, bancPstRappel()];
    }
    if (!$magasin) { return [403, ['status' => 'error', 'description' => 'FORBIDDEN', 'errors' => []]]; }
    if ($m === 'POST' && $chem === '/employees') {
        $b = is_array($b) ? $b : [];
        if (!preg_match('/^[0-9]{4}$/', (string) ($b['pin'] ?? '')) || (int) ($b['id_shop'] ?? 0) !== 3 || trim((string) ($b['phone'] ?? '')) === '') {
            return [422, ['status' => 'error', 'description' => 'VALIDATION_ERROR', 'message' => 'phone, pin and id_shop are required']];
        }
        foreach ($E['emp'] as $x) { if (preg_replace('/\D/', '', (string) $x['phone']) === preg_replace('/\D/', '', (string) $b['phone'])) { return [409, ['status' => 'error', 'description' => 'PHONE_ALREADY_EXISTS']]; } }
        $id = $E['suivant']++;
        $E['emp'][$id] = ['id' => $id, 'id_shop' => 3, 'name' => (string) $b['name'], 'surname' => (string) $b['surname'], 'display_name' => (string) ($b['display_name'] ?? ''),
            'phone' => (string) $b['phone'], 'phone_country' => (string) ($b['phone_country'] ?? 'BE'), 'lang_code' => (string) ($b['lang_code'] ?? 'fr'),
            'employment_type' => (string) ($b['employment_type'] ?? ''), 'franchise_role' => 'employee', 'money_per_hour' => null, 'soft_delete' => 0, 'active' => 1, 'pin_set' => true, 'login_ready' => true,
            'workstations' => array_map(static fn ($w) => ['id' => (int) $w, 'name' => $E['ws'][(int) $w]['name'] ?? ''], (array) ($b['workstations'] ?? [])), 'positions' => []];
        unset($b['pin']);   // le banc ne garde pas le PIN
        $E['ecrit'][] = ['POST', $chem, $b + ['pin' => '••••']];
        bancPstEtat($E);
        return [201, ['success' => true, 'data' => $E['emp'][$id]]];
    }
    if (preg_match('#^/employees/(\d+)$#', $chem, $x)) {
        $e = $E['emp'][(int) $x[1]] ?? null;
        if ($e === null) { return [404, ['status' => 'error', 'description' => 'EMPLOYEE_NOT_FOUND']]; }
        if ($m === 'GET') { return [200, ['data' => $e]]; }
        if ($m === 'PATCH') {
            // GET /banc/personnel-refus-taux (05/12/2026, décision 06) : TF Buddy refuse le taux horaire, rien n'est écrit.
            if (!empty($E['refusTaux']) && is_array($b) && array_key_exists('money_per_hour', $b)) { return [422, ['status' => 'error', 'description' => 'VALIDATION_ERROR']]; }
            $sd = (int) (is_array($b) ? ($b['soft_delete'] ?? $e['soft_delete']) : $e['soft_delete']) ? 1 : 0;
            $E['emp'][$e['id']]['soft_delete'] = $sd; $E['emp'][$e['id']]['active'] = $sd ? 0 : 1;
            // Le PIN (4 chiffres, jamais noté) et le téléphone (04/12/2026) : comme TF Buddy, phone_e164 recalculé.
            if (is_array($b) && array_key_exists('pin', $b)) {
                if (!preg_match('/^[0-9]{4}$/', (string) $b['pin'])) { return [422, ['success' => false, 'error' => 'INVALID_PIN']]; }
                $E['emp'][$e['id']]['pin_set'] = true; $b['pin'] = '••••';
            }
            if (is_array($b) && array_key_exists('phone', $b)) {
                $f = bancPstE164((string) $b['phone'], (string) ($b['phone_country'] ?? ''));
                foreach ($E['emp'] as $o) { if ($o['id'] !== $e['id'] && $f !== null && ($o['phone_e164'] ?? null) === $f) { return [409, ['success' => false, 'error' => 'PHONE_ALREADY_EXISTS']]; } }
                $E['emp'][$e['id']]['phone'] = (string) $b['phone']; $E['emp'][$e['id']]['phone_country'] = (string) ($b['phone_country'] ?? ''); $E['emp'][$e['id']]['phone_e164'] = $f;
            }
            // Les champs de la fiche (04/12/2026) : repris tels quels, comme TF Buddy.
            foreach (['name', 'surname', 'display_name', 'lang_code', 'employment_type', 'franchise_role', 'money_per_hour'] as $k) {
                if (is_array($b) && array_key_exists($k, $b)) { $E['emp'][$e['id']][$k] = $b[$k]; }
            }
            $E['ecrit'][] = ['PATCH', $chem, $b];
            bancPstEtat($E);
            return [200, ['success' => true, 'data' => $E['emp'][$e['id']]]];
        }
    }
    return null;
}
