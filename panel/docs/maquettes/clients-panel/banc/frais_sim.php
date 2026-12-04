<?php
declare(strict_types=1);

/*
 * Le banc : TF Buddy simulé pour les frais du magasin (04/12/2026, audit de reprise F, bloquants 1-3 ; panel/src/frais.php).
 * Les formes sont celles du contrat de TF Buddy (openapi de test, « Shop — franchisee Shop ») et du panel TF Buddy
 * (ShopCostRepository, views/shop/costs.twig) :
 *   GET    /costs                              [{id, name}]  — les types de frais
 *   GET    /shops/{s}/costs?period=AAAA-MM     [{id, id_shop, id_cost, cost_name, date, amount, description}]  (la lecture du panel)
 *   GET    /shops/{s}/owner/costs?period=      {period, total, items: [{id, date, amount, description, cost_name}]}
 *   POST   /shops/{s}/costs                    201 {status, message, inserted_id} ; date et montant requis (0 = absent)
 *   PATCH  /shops/costs/{id}                   204, sans corps (aucun contrôle du magasin chez TF Buddy)
 *   DELETE /shops/costs/{id}                   200 {status, message}
 *   POST   /shops/{s}/costs/copy {target_period}  supprime le mois cible, recopie le mois d'avant (jour borné à la fin du
 *                                              mois) ; 201 {inserted_id: {copied, target_period}} ; rien avant : NO_COSTS_IN_PREVIOUS_MONTH
 * Tout jeton valide passe (TF Buddy ne contrôle que le jeton). Données FICTIVES ; le magasin 5 a une ligne (le leurre
 * LEURRE-AUTRE-MAGASIN) que l'écran du magasin 3 ne doit jamais montrer ni écrire. Il garde ses écritures
 * (banc-frais.json) ; GET /banc/frais-raz le remet à zéro.
 */

const BANC_FRAIS_TYPES = [1 => 'Loyer', 2 => 'Énergie', 3 => 'Frais de bureau', 4 => 'Frais de vente', 5 => 'Assurances',
    6 => 'Entretien et réparations', 7 => 'Honoraires', 8 => 'Autres charges d’exploitation', 9 => 'Charges financières'];

function bancFraisFichier(): string { return sys_get_temp_dir() . '/banc-frais.json'; }
function bancFraisDepart(): array
{
    $l = static fn (int $id, int $shop, int $type, string $date, string $m, string $desc) => ['id' => $id, 'id_shop' => $shop, 'id_cost' => $type, 'date' => $date, 'amount' => $m, 'description' => $desc];
    return ['n' => 500, 'lignes' => [
        $l(401, 3, 1, '2026-11-01', '2400.00', 'Loyer du magasin'),
        $l(402, 3, 7, '2026-11-05', '350.00', 'Comptable'),
        $l(403, 3, 2, '2026-11-12', '410.50', 'Électricité'),
        $l(404, 3, 2, '2026-11-15', '62.30', 'Eau'),
        $l(405, 3, 5, '2026-11-01', '118.00', 'Assurance incendie'),
        $l(406, 3, 9, '2026-11-30', '38.90', ''),
        $l(407, 3, 1, '2026-12-01', '2400.00', 'Loyer du magasin'),
        $l(408, 3, 7, '2026-12-05', '350.00', 'Comptable'),
        $l(409, 3, 1, '2027-01-01', '2400.00', 'Loyer du magasin'),
        $l(410, 5, 1, '2026-12-01', '999.00', 'LEURRE-AUTRE-MAGASIN'),
    ]];
}
function bancFraisEtat(?array $E = null): array
{
    if ($E !== null) { file_put_contents(bancFraisFichier(), json_encode($E)); return $E; }
    $x = is_file(bancFraisFichier()) ? json_decode((string) file_get_contents(bancFraisFichier()), true) : null;
    return is_array($x) ? $x : bancFraisDepart();
}
/** Une ligne telle que /shops/{s}/costs la rend. */
function bancFraisLigne(array $r): array { return $r + ['cost_name' => BANC_FRAIS_TYPES[(int) $r['id_cost']] ?? '']; }
function bancFraisDuMois(array $E, int $shop, string $ym): array
{
    $L = array_values(array_filter($E['lignes'], static fn ($r) => (int) $r['id_shop'] === $shop && substr((string) $r['date'], 0, 7) === $ym));
    usort($L, static fn ($a, $b) => [$a['date'], $a['id']] <=> [$b['date'], $b['id']]);
    return array_map('bancFraisLigne', $L);
}

/** TF Buddy simulé pour les frais : [code, corps] ; null si la route n'est pas la sienne. */
function bancFrais(string $m, string $chem, array $Q, ?array $b): ?array
{
    if ($m === 'GET' && $chem === '/costs') { return [200, array_map(static fn ($k, $v) => ['id' => $k, 'name' => $v], array_keys(BANC_FRAIS_TYPES), BANC_FRAIS_TYPES)]; }
    if (preg_match('#^/shops/(\d+)/(owner/)?costs$#', $chem, $x) && $m === 'GET') {
        $ym = preg_match('/^\d{4}-\d{2}$/', (string) ($Q['period'] ?? '')) ? $Q['period'] : date('Y-m');
        $L = bancFraisDuMois(bancFraisEtat(), (int) $x[1], $ym);
        if (($x[2] ?? '') === '') { return [200, $L]; }
        return [200, ['period' => $ym, 'total' => round(array_sum(array_map(static fn ($r) => (float) $r['amount'], $L)), 2),
            'items' => array_map(static fn ($r) => array_intersect_key($r, array_flip(['id', 'date', 'amount', 'description', 'cost_name'])), $L)]];
    }
    if ($m === 'POST' && preg_match('#^/shops/(\d+)/costs$#', $chem, $x)) {
        if (empty($b['date']) || empty($b['amount'])) { return [404, ['status' => 'error', 'description' => 'MISSING_INSERT_DATA']]; }
        $E = bancFraisEtat(); $id = ++$E['n'];
        $E['lignes'][] = ['id' => $id, 'id_shop' => (int) $x[1], 'id_cost' => (int) ($b['id_cost'] ?? 8), 'date' => substr((string) $b['date'], 0, 10),
            'amount' => number_format((float) $b['amount'], 2, '.', ''), 'description' => (string) ($b['description'] ?? '')];
        bancFraisEtat($E);
        return [201, ['status' => 'success', 'message' => 'Inserted', 'inserted_id' => $id]];
    }
    if (preg_match('#^/shops/costs/(\d+)$#', $chem, $x) && ($m === 'PATCH' || $m === 'DELETE')) {
        $E = bancFraisEtat(); $vu = false;
        foreach ($E['lignes'] as $i => $r) {
            if ((int) $r['id'] !== (int) $x[1]) { continue; }
            $vu = true;
            if ($m === 'DELETE') { unset($E['lignes'][$i]); continue; }
            foreach (['id_cost', 'date', 'amount', 'description', 'id_shop'] as $k) { if (array_key_exists($k, $b ?? [])) { $E['lignes'][$i][$k] = $k === 'amount' ? number_format((float) $b[$k], 2, '.', '') : $b[$k]; } }
        }
        $E['lignes'] = array_values($E['lignes']);
        bancFraisEtat($E);
        if ($m === 'DELETE') { return [200, ['status' => 'success', 'message' => $vu ? '1' : '0']]; }
        return [204, null];
    }
    if ($m === 'POST' && preg_match('#^/shops/(\d+)/costs/copy$#', $chem, $x)) {
        $t = (string) ($b['target_period'] ?? '');
        if ($t === '') { return [400, ['status' => 'error', 'description' => 'MISSING_TARGET_PERIOD']]; }
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $t)) { return [400, ['status' => 'error', 'description' => 'INVALID_PERIOD_FORMAT']]; }
        $shop = (int) $x[1]; $avant = date('Y-m', strtotime($t . '-01 -1 month'));
        $E = bancFraisEtat();
        $src = bancFraisDuMois($E, $shop, $avant);
        if ($src === []) { return [400, ['status' => 'error', 'description' => 'NO_COSTS_IN_PREVIOUS_MONTH']]; }
        $E['lignes'] = array_values(array_filter($E['lignes'], static fn ($r) => !((int) $r['id_shop'] === $shop && substr((string) $r['date'], 0, 7) === $t)));
        $fin = (int) date('t', strtotime($t . '-01'));
        foreach ($src as $r) {
            $E['lignes'][] = ['id' => ++$E['n'], 'id_shop' => $shop, 'id_cost' => (int) $r['id_cost'], 'date' => $t . '-' . str_pad((string) min((int) substr($r['date'], 8, 2), $fin), 2, '0', STR_PAD_LEFT),
                'amount' => $r['amount'], 'description' => $r['description']];
        }
        bancFraisEtat($E);
        return [201, ['status' => 'success', 'message' => 'Copied', 'inserted_id' => ['copied' => true, 'target_period' => $t]]];
    }
    return null;
}
