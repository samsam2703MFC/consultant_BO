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
 */

const BANC_PST_SECTEURS = [13000 => [1, 'Boulangerie'], 16100 => [1, 'Boulangerie'], 15300 => [2, 'Pâtisserie'], 81125 => [2, 'Pâtisserie'],
    23000 => [3, 'Sandwicherie'], 21300 => [3, 'Sandwicherie'], 14100 => [4, 'Traiteur'], 21100 => [4, 'Traiteur'], 21200 => [4, 'Traiteur']];

function bancPstFichier(): string { return sys_get_temp_dir() . '/banc-personnel.json'; }
function bancPstDepart(): array
{
    $ws = [[11, 'Boulanger', 1], [12, 'Pâtissier', 2], [13, 'Sandwichs', 3], [14, 'Traiteur', 4], [21, 'Vente comptoir', null], [22, 'Caisse', null], [23, 'Plonge et nettoyage', null], [24, 'Livraison', null]];
    $W = []; foreach ($ws as [$id, $n, $s]) { $W[$id] = ['id' => $id, 'name' => $n, 'sector_id' => $s, 'active' => 1]; }
    $p = static fn (int $id, string $pre, string $nom, array $postes, string $fn, string $ct, float $taux, int $sd = 0, string $role = 'employee') => ['id' => $id, 'id_shop' => 3,
        'name' => $pre, 'surname' => $nom, 'display_name' => $pre . ' ' . mb_substr($nom, 0, 1) . '.', 'phone' => '+3247000' . str_pad((string) $id, 4, '0', STR_PAD_LEFT), 'phone_country' => 'BE',
        'lang_code' => 'fr', 'employment_type' => $ct, 'franchise_role' => $role, 'money_per_hour' => $taux, 'soft_delete' => $sd, 'active' => $sd ? 0 : 1, 'pin_set' => true, 'login_ready' => !$sd,
        'workstations' => array_map(static fn ($w) => ['id' => $w, 'name' => $W[$w]['name']], $postes), 'positions' => [['name' => $fn]]];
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
    $A = []; foreach ($E as $e) { $A[$e['id']] = $e; }
    return ['ws' => $W, 'emp' => $A, 'suivant' => 70, 'ecrit' => []];
}
function bancPstEtat(?array $E = null): array
{
    if ($E !== null) { file_put_contents(bancPstFichier(), json_encode($E, JSON_UNESCAPED_UNICODE)); return $E; }
    $x = is_file(bancPstFichier()) ? json_decode((string) file_get_contents(bancPstFichier()), true) : null;
    return is_array($x) && isset($x['emp']) ? $x : bancPstEtat(bancPstDepart());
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
    if (!preg_match('#^/(operational-framework/workstations$|employees(/\d+)?$|shops/3/(employees|task-reminders)$)#', $chem)) { return null; }
    $E = bancPstEtat();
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
            $sd = (int) (is_array($b) ? ($b['soft_delete'] ?? $e['soft_delete']) : $e['soft_delete']) ? 1 : 0;
            $E['emp'][$e['id']]['soft_delete'] = $sd; $E['emp'][$e['id']]['active'] = $sd ? 0 : 1;
            $E['ecrit'][] = ['PATCH', $chem, $b];
            bancPstEtat($E);
            return [200, ['success' => true, 'data' => $E['emp'][$e['id']]]];
        }
    }
    return null;
}
