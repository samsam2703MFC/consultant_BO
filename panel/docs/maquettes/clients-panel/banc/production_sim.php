<?php
declare(strict_types=1);
/* Banc : le menu Production de TF Buddy simulé (03/12/2026), pour La journée › Production › Modèle de la semaine et
 * Retours (panel/src/production_tfb.php). Magasin 3. Les NOMS des produits et leurs catégories sont ceux du réseau
 * (produits-gosselies.json) ; TOUT LE RESTE EST FICTIF : les quantités du modèle, les ventes des six semaines, le
 * rapprochement du jour, les ventes à reprendre, le stock. L'état (modèle enregistré, validation, retours) vit dans un
 * fichier temporaire ; GET /banc/production-raz le remet à zéro. Comme TF Buddy : ces routes ne répondent qu'au compte du
 * magasin. Ce que le cockpit écrit est noté dans banc-production-ecrit.json. */

function bancPrdFichier(): string { return sys_get_temp_dir() . '/banc-production.json'; }

/** Les produits du modèle : une sélection des produits du réseau, à la pièce. */
function bancPrdProduits(): array
{
    static $P = null;
    if ($P !== null) { return $P; }
    $duree = ['Viennoiserie Ind.' => 'SSL', 'Petite Boulangerie' => 'SSL', 'Sandwiches garnis' => 'SSL', 'Salades' => 'SSL', 'Quiches' => 'MSL',
        'Tartes – Ø 28 cm' => 'MSL', 'Entremets - Individuel' => 'MSL', 'Soupes' => 'MSL', 'Plat Prepare - Chaud' => 'MSL', 'Boissons froides' => 'LSL'];
    $P = [];
    foreach (bancPdtSource()['produits'] as $p) {
        if ((int) $p['is_divisible'] === 1 || !isset($duree[$p['category_name']])) { continue; }
        $P[(int) $p['id']] = ['id' => (int) $p['id'], 'name' => trim($p['name']), 'cat' => $p['category_name'], 'duree' => $duree[$p['category_name']], 'idcat' => (int) $p['id_category']];
    }
    return $P;
}

/** Un nombre fictif mais stable, tiré d'un produit et d'un rang. */
function bancPrdN(int $id, int $i, int $min, int $max): int { return $min + (int) (hexdec(substr(md5($id . ':' . $i), 0, 6)) % ($max - $min + 1)); }

function bancPrdDepart(): array
{
    $M = [];
    $k = 0;
    foreach (bancPrdProduits() as $id => $p) {
        $k++;
        $base = ['Viennoiserie Ind.' => [8, 30], 'Petite Boulangerie' => [6, 24], 'Sandwiches garnis' => [4, 14], 'Salades' => [3, 10], 'Quiches' => [2, 6],
            'Tartes – Ø 28 cm' => [1, 3], 'Entremets - Individuel' => [2, 8], 'Soupes' => [2, 6], 'Plat Prepare - Chaud' => [2, 7], 'Boissons froides' => [6, 12]][$p['cat']];
        $J = [];
        for ($i = 0; $i < 7; $i++) { $J[] = $i === 6 && $p['cat'] !== 'Viennoiserie Ind.' && $p['cat'] !== 'Petite Boulangerie' ? 0 : bancPrdN($id, $i, $base[0], $base[1]); }
        // Fictif : trois produits à compléter (un jour vide, ou jamais réglés).
        if ($k % 11 === 4) { $J[2] = null; }
        if ($k % 13 === 7) { $J = null; }
        $M[$id] = ['weekdays' => $J, 'overrides' => [], 'revision' => 3 + $k % 4, 'mandatory' => in_array($p['cat'], ['Viennoiserie Ind.', 'Petite Boulangerie'], true) && $k % 2 === 0, 'seasonal' => $p['cat'] === 'Tartes – Ø 28 cm' && $k % 2 === 1];
    }
    return ['modele' => $M, 'approuve' => [], 'retours' => [], 'jour' => 41, 'mvt' => 90000, 'plan' => 7, 'rec' => [], 'rebut' => [], 'clot' => [], 'relance' => [], 'n' => 500];
}

function bancPrdEtat(?array $E = null): array
{
    if ($E !== null) { file_put_contents(bancPrdFichier(), json_encode($E, JSON_UNESCAPED_UNICODE)); return $E; }
    $E = json_decode((string) @file_get_contents(bancPrdFichier()), true);
    return is_array($E) && isset($E['modele'], $E['rec']) ? $E : bancPrdEtat(bancPrdDepart());
}

function bancPrdNote(string $m, string $chem, $b): void
{
    $f = sys_get_temp_dir() . '/banc-production-ecrit.json';
    $J = json_decode((string) @file_get_contents($f), true) ?: [];
    $J[] = [$m, $chem, $b];
    file_put_contents($f, json_encode($J, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
}

/** Les événements fictifs (le calendrier du réseau) : la Saint-Nicolas, le 6 décembre. */
function bancPrdEvenements(string $date): array
{
    $d = new DateTimeImmutable($date . ' 12:00');
    $lundi = $d->modify('-' . ((int) $d->format('N') - 1) . ' days');
    $out = [];
    foreach ([['2026-12-06', 'Saint-Nicolas', '2025-12-06'], ['2026-12-24', 'Réveillon de Noël', '2025-12-24'], ['2026-12-31', 'Réveillon du Nouvel An', '2025-12-31']] as [$j, $n, $c]) {
        if ($j >= $lundi->format('Y-m-d') && $j <= $lundi->modify('+6 days')->format('Y-m-d')) { $out[] = ['event_date' => $j, 'name' => $n, 'comparison_date' => $c]; }
    }
    return $out;
}

/** Le rapprochement du jour (fictif) : douze produits du modèle. */
function bancPrdRapprochement(string $date, array $E): array
{
    $L = [];
    $i = 0;
    foreach (array_slice(bancPrdProduits(), 0, 30, true) as $id => $p) {
        if ($p['cat'] === 'Boissons froides' || $p['cat'] === 'Soupes' || $i >= 15) { continue; }
        $i++;
        // Les trois derniers (lot 4) : sans activité ce jour (ni production, ni vente) ; « avec activité » les cache.
        $calme = $i > 12;
        $ouv = bancPrdN($id, 20, 0, 4); $prod = $calme ? 0 : bancPrdN($id, 21, 8, 30); $vendus = $calme ? 0 : bancPrdN($id, 22, 4, $prod); $remb = $i === 3 ? 1 : 0;
        $repris = 0;
        foreach ($E['retours'][$date] ?? [] as $r) { if ((int) $r['id_product'] === $id) { $repris += (float) $r['quantity']; } }
        $att = $ouv + $prod - $vendus + $remb + $repris;
        $compte = $i === 5 ? null : ($i === 2 ? $att - 2 : ($i === 7 ? $att + 1 : $att));
        $apres = $i === 4 ? 1 : 0;
        $f = static fn ($q) => $q === null ? null : number_format((float) $q, 4, '.', '');
        $L[] = ['product_id' => $id, 'name' => $p['name'], 'unit' => 'pièce', 'sku' => (string) $id, 'opening_quantity' => $f($ouv), 'production_quantity' => $f($prod), 'other_quantity' => $f(0),
            'sold_quantity' => $f($vendus), 'gross_sold_quantity' => $f($vendus + $remb), 'refunded_quantity' => $f($remb), 'returned_quantity' => $f($repris), 'before_opening_quantity' => $f(0),
            'expected_quantity' => $f($att), 'counted_quantity' => $f($compte), 'current_quantity' => $f($att - $apres), 'adjustment_quantity' => $f($compte === null ? null : 0),
            'subsequent_quantity' => $f(-$apres), 'difference' => $f($compte === null ? null : $compte - $att), 'counted_at_utc' => $compte === null ? null : $date . 'T18:4' . ($i % 10) . ':00Z',
            'kitchen_counted_at_utc' => $compte === null ? null : $date . 'T17:3' . ($i % 10) . ':00Z', 'requires_recount' => $i === 9, 'can_recount_now' => $i === 9 || $i === 2,
            'warnings' => array_values(array_filter([$compte === null ? 'missing_count' : null, $i === 3 ? 'refund_distinct_from_return' : null, $i === 4 ? 'unposted_sale_after_count' : null]))];
    }
    $ap = $E['approuve'][$date] ?? null;
    $version = hash('sha256', json_encode([$L, $ap]));
    return ['shop_id' => 3, 'shop_name' => 'Gosselies', 'pilot_enabled' => true, 'date' => $date, 'version' => $version, 'status' => $ap ? 'approved' : 'open',
        'can_approve' => $date <= date('Y-m-d'), 'can_configure' => false, 'warnings' => [], 'today' => date('Y-m-d'), 'timezone' => 'Europe/Brussels',
        'approval' => $ap, 'lines' => $L];
}

/** Les ventes du jour dont un retour peut se reprendre (fictives). */
function bancPrdVentes(string $date, array $E, ?string $curseur = null, bool $toutes = false): array
{
    $S = [];
    $ids = array_keys(bancPrdProduits());
    // Six ventes (FICTIVES), par pages de quatre (le vrai : cent) : la seconde page au curseur `next_cursor` (lot 4).
    foreach ([[0, 2, '09:14'], [5, 1, '11:42'], [9, 3, '12:18'], [14, 1, '15:05'], [3, 2, '16:20'], [7, 1, '17:48']] as $n => [$k, $q, $h]) {
        $id = $ids[$k] ?? $ids[0];
        $mid = (string) (88000 + $n);
        $rep = 0.0;
        foreach ($E['retours'][$date] ?? [] as $r) { if ($r['sale_movement_id'] === $mid) { $rep += (float) $r['quantity']; } }
        if ($q - $rep <= 0) { continue; }
        $S[] = ['sale_movement_id' => $mid, 'id_product' => $id, 'occurred_at' => $date . 'T' . sprintf('%02d', (int) substr($h, 0, 2) - 1) . substr($h, 2) . ':00Z',
            'issued_quantity' => number_format($q, 4, '.', ''), 'returned_quantity' => number_format($rep, 4, '.', ''), 'remaining_quantity' => number_format($q - $rep, 4, '.', '')];
    }
    if ($toutes) { return ['shop_id' => 3, 'date' => $date, 'sales' => $S, 'next_cursor' => null]; }
    $p2 = $curseur === 'page-2';
    return ['shop_id' => 3, 'date' => $date, 'sales' => array_slice($S, $p2 ? 4 : 0, 4), 'next_cursor' => !$p2 && count($S) > 4 ? 'page-2' : null];
}

/** Le stock en direct d'un produit (fictif) : le suivi du jour. */
function bancPrdStock(int $id, string $date, array $E): array
{
    $s = bancPrdN($id, 30, 2, 15);
    foreach ($E['retours'][$date] ?? [] as $r) { if ((int) $r['id_product'] === $id && $r['disposition'] === 'resalable') { $s += (float) $r['quantity']; } }
    foreach (bancPrdReceptions($date, $E) as $r) { if ((int) $r['id_product'] === $id) { $s += (float) $r['corrected_quantity']; } }
    foreach ($E['rebut'][$date] ?? [] as $r) { if ((int) $r['id_product'] === $id) { $s -= (float) $r['quantity']; } }
    return ['id_product' => $id, 'name' => bancPrdProduits()[$id]['name'] ?? '', 'initialized' => $id !== array_keys(bancPrdProduits())[14], 'current_stock' => number_format($s, 4, '.', ''),
        'last_movement_id' => (string) ($E['mvt'] + $id % 97)];
}

/* ── Le registre de production du jour (04/12/2026, FICTIF) : cuissons, réceptions, rebut, journal, clôture ─────────── */

const BANC_PRD_GROUPES = [1 => 'Boulangerie', 2 => 'Traiteur', 3 => 'Pâtisserie', 4 => 'Boissons'];
const BANC_PRD_SECTEURS = [1 => 'Fournil', 2 => 'Cuisine', 3 => 'Comptoir'];

function bancPrdGroupe(string $cat): int
{
    return in_array($cat, ['Viennoiserie Ind.', 'Petite Boulangerie'], true) ? 1 : (in_array($cat, ['Tartes – Ø 28 cm', 'Entremets - Individuel'], true) ? 3 : ($cat === 'Boissons froides' ? 4 : 2));
}
function bancPrdSecteur(string $cat): int { $g = bancPrdGroupe($cat); return $g === 2 ? 2 : ($g === 4 ? 3 : 1); }
/** Les périodes de vente d'un produit : toute l'année, l'hiver pour les tartes, aucune pour quelques-uns. */
function bancPrdPeriodes(int $id, string $cat): array
{
    if ($id % 7 === 3) { return []; }
    return $cat === 'Tartes – Ø 28 cm' ? [['id' => 2]] : [['id' => 1]];
}

/** L'état du registre : prêt, actif. */
function bancPrdPret(): array { return ['state' => 'ACTIVE', 'ready' => true, 'ledger_active' => true, 'blockers' => [], 'warnings' => [], 'revision' => 3]; }

/** Les trois cuissons du jour : les neuf premiers produits du modèle. */
function bancPrdCuissons(): array
{
    $ids = array_slice(array_keys(bancPrdProduits()), 0, 9);
    $C = [];
    foreach ([['Matin', '05:00', '07:30'], ['Midi', '09:30', '11:00'], ['Après-midi', '13:30', '15:00']] as $ci => [$nom, $a, $b]) {
        $L = [];
        foreach (array_slice($ids, $ci * 3, 3) as $k => $id) { $L[] = ['id_cycle_line' => (string) (700000 + $ci * 100 + $k), 'id_product' => (int) $id, 'planned_quantity' => (string) bancPrdN((int) $id, 50 + $ci, 6, 18)]; }
        $C[] = ['id_cycle' => (string) (88100 + $ci), 'key' => 'c' . ($ci + 1), 'name' => $nom, 'start' => $a, 'end' => $b, 'lines' => $L];
    }
    return $C;
}

/** Les réceptions du jour ; aujourd'hui commence avec la première cuisson reçue en partie et une réception sans cuisson. */
function bancPrdReceptions(string $date, array $E): array
{
    if (isset($E['rec'][$date])) { return $E['rec'][$date]; }
    if ($date !== date('Y-m-d')) { return []; }
    $C = bancPrdCuissons();
    $l = $C[0]['lines'][0];
    return [['id' => '61001', 'id_product' => $l['id_product'], 'id_cycle_line' => $l['id_cycle_line'], 'quantity' => $l['planned_quantity'], 'corrected_quantity' => $l['planned_quantity'],
            'received_at' => $date . 'T05:42:00Z', 'later_count_boundary' => null],
        ['id' => '61002', 'id_product' => $C[1]['lines'][0]['id_product'], 'id_cycle_line' => null, 'quantity' => '6.0000', 'corrected_quantity' => '6.0000',
            'received_at' => $date . 'T08:15:00Z', 'later_count_boundary' => null]];
}

/** Le plan du jour avec ce qui est reçu : cuissons, réceptions affectées, à affecter. */
function bancPrdPlan(string $date, array $E): array
{
    $R = bancPrdReceptions($date, $E);
    $fait = [];
    foreach ($R as $r) { if ($r['id_cycle_line'] !== null) { $fait[$r['id_cycle_line']] = ($fait[$r['id_cycle_line']] ?? 0) + (float) $r['corrected_quantity']; } }
    $C = [];
    foreach (bancPrdCuissons() as $c) {
        $L = [];
        foreach ($c['lines'] as $l) {
            $f = $fait[$l['id_cycle_line']] ?? 0.0;
            $L[] = $l + ['produced_quantity' => number_format($f, 4, '.', ''), 'remaining_quantity' => number_format(max(0, (float) $l['planned_quantity'] - $f), 4, '.', '')];
        }
        $C[] = ['id_cycle' => $c['id_cycle'], 'key' => $c['key'], 'name' => $c['name'], 'start_at' => $date . 'T' . $c['start'] . ':00Z', 'end_at' => $date . 'T' . $c['end'] . ':00Z', 'lines' => $L];
    }
    return ['exists' => true, 'id' => '88001', 'revision' => $E['plan'] ?? 7, 'day_revision' => $E['jour'], 'today' => date('Y-m-d'), 'day_status' => isset($E['clot'][$date]) ? 'closed' : 'open',
        'cycles' => $C, 'receipts' => array_values(array_filter($R, static fn ($r) => $r['id_cycle_line'] !== null)),
        'unallocated_receipts' => array_values(array_filter($R, static fn ($r) => $r['id_cycle_line'] === null))];
}

/** Le journal du jour : quelques ventes, une en échec (tant que les ventes ne sont pas relancées), une à rapprocher. */
function bancPrdJournal(string $date, array $E, ?string $curseur): array
{
    $ids = array_slice(array_keys(bancPrdProduits()), 0, 9);
    $L = [];
    foreach ($ids as $k => $id) {
        $etat = $k === 2 && empty($E['relance'][$date]) ? 'FAILED' : ($k === 4 ? 'RECONCILIATION_REQUIRED' : 'APPLIED');
        $L[] = ['id' => (string) (77000 + $k), 'id_product' => (int) $id, 'source_type' => 'sale', 'occurred_at' => $date . 'T' . sprintf('%02d:%02d', 7 + $k, ($k * 17) % 60) . ':00Z', 'state' => $etat, 'quantity' => (string) (1 + $k % 3)];
    }
    $de = $curseur !== null && $curseur !== '' ? max(0, (int) $curseur - 77000) : 0;
    $page = array_slice($L, $de, 6);
    return ['events' => $page, 'next_cursor' => $de + 6 < count($L) ? (string) (77000 + $de + 6) : null];
}

/** L'espace de clôture : les produits des cuissons, leur stock, ce qui reste à recevoir, les événements à rapprocher. */
function bancPrdClotureEspace(string $date, array $E): array
{
    $P = bancPrdProduits();
    $pl = bancPrdPlan($date, $E);
    $cl = $E['clot'][$date] ?? null;
    $L = []; $G = [];
    foreach ($pl['cycles'] as $c) {
        foreach ($c['lines'] as $l) {
            $s = bancPrdStock($l['id_product'], $date, $E);
            $x = $cl['lines'][(string) $l['id_product']] ?? null;
            $L[] = ['id_product' => $l['id_product'], 'name' => $s['name'], 'current_stock' => $s['current_stock'], 'expected_last_movement_id' => $s['last_movement_id'], 'initialized' => $s['initialized'],
                'calculated_remaining' => $s['current_stock'], 'allow_carryover' => $P[$l['id_product']]['duree'] !== 'SSL', 'lost_demand_estimate' => null, 'later_count_boundary' => null,
                'counted_quantity' => $x['counted'] ?? null, 'keep_quantity' => $x['keep'] ?? null, 'new_waste_quantity' => $x['waste'] ?? null];
            if ((float) $l['remaining_quantity'] > 0) { $G[] = ['id_cycle_line' => $l['id_cycle_line'], 'id_product' => $l['id_product'], 'remaining_quantity' => $l['remaining_quantity']]; }
        }
    }
    $ev = array_values(array_filter(bancPrdJournal($date, $E, null)['events'], static fn ($e) => $e['state'] === 'RECONCILIATION_REQUIRED'));
    return ['shop_id' => 3, 'date' => $date, 'settings' => ['shop_id' => 3], 'readiness' => bancPrdPret(),
        'closing' => ['day_revision' => $E['jour'], 'closing_revision' => $cl['revision'] ?? 0, 'id_closing' => $cl['id'] ?? null, 'day_status' => $cl !== null ? 'closed' : 'open',
            'closed_at' => $cl['at'] ?? null, 'today' => date('Y-m-d'), 'lines' => $L, 'execution_gaps' => $G, 'unallocated_receipts' => $pl['unallocated_receipts'], 'execution_exceptions' => [], 'warnings' => []],
        'events' => ['events' => $ev, 'next_cursor' => null]];
}

/** Les écritures du registre (comme ProductionService les contrôle) ; notées dans banc-production-ecrit.json. */
function bancPrdRegistreEcrire(string $m, string $chem, $b, string $date, array $E): array
{
    $conflit = static fn (string $d) => [409, ['success' => false, 'description' => $d]];
    $b = is_array($b) ? $b : [];
    if (!preg_match('/^[A-Za-z0-9._:-]{1,80}$/', (string) ($b['request_id'] ?? ''))) { return [422, ['success' => false, 'description' => 'invalid']]; }
    if (($b['expected_day_revision'] ?? null) !== $E['jour']) { return $conflit('DAY_REVISION_CONFLICT'); }
    $R = bancPrdReceptions($date, $E);
    if ($chem === '/panel/shops/3/production/waste') {
        $l = $b['lines'][0] ?? null;
        if (!is_array($l) || !in_array($l['reason'] ?? '', ['expiration', 'damage', 'quality', 'tasting', 'other_waste'], true) || ($l['reason'] === 'other_waste' && ($b['comment'] ?? null) === null)) { return [422, ['success' => false, 'description' => 'invalid']]; }
        $s = bancPrdStock((int) $l['id_product'], $date, $E);
        if (!$s['initialized'] || $s['current_stock'] !== number_format((float) $l['expected_stock'], 4, '.', '') || $s['last_movement_id'] !== ($l['expected_last_movement_id'] ?? null)) { return $conflit('STOCK_CONFLICT'); }
        $E['rebut'][$date][] = ['id_product' => (int) $l['id_product'], 'quantity' => $l['quantity'], 'reason' => $l['reason']];
        $E['jour']++; $E['mvt']++; bancPrdEtat($E);
        return [200, ['success' => true, 'data' => ['id_document' => 'W-' . $E['mvt'], 'day_revision' => $E['jour'], 'lines' => $b['lines']]]];
    }
    if ($chem === '/panel/shops/3/production/sales/retry') {
        $E['relance'][$date] = true; $E['jour']++; bancPrdEtat($E);
        return [200, ['success' => true, 'data' => ['applied' => 1, 'new_movements' => 1, 'shared_movements' => 0, 'excluded' => 0, 'skipped' => [], 'remaining' => 0, 'day_status' => 'open']]];
    }
    if (isset($E['clot'][$date]) && !str_contains($chem, '/corrections')) { return $conflit('DAY_CLOSED'); }
    if ($chem === '/panel/shops/3/production/receipts/cycle') {
        if (($b['expected_revision'] ?? null) !== ($E['plan'] ?? 7) || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', (string) ($b['received_at'] ?? ''))) { return [422, ['success' => false, 'description' => 'invalid']]; }
        foreach ((array) $b['lines'] as $l) {
            $s = bancPrdStock((int) $l['id_product'], $date, $E);
            if ($s['current_stock'] !== number_format((float) $l['expected_stock'], 4, '.', '')) { return $conflit('STOCK_CONFLICT'); }
            $E['n']++;
            $R[] = ['id' => (string) (61000 + $E['n']), 'id_product' => (int) $l['id_product'], 'id_cycle_line' => (string) $l['id_cycle_line'], 'quantity' => number_format((float) $l['quantity'], 4, '.', ''),
                'corrected_quantity' => number_format((float) $l['quantity'], 4, '.', ''), 'received_at' => $b['received_at'], 'later_count_boundary' => null];
        }
        $E['rec'][$date] = $R; $E['jour']++; $E['mvt']++; bancPrdEtat($E);
        return [200, ['success' => true, 'data' => ['day_revision' => $E['jour'], 'receipts' => count((array) $b['lines'])]]];
    }
    if (preg_match('#^/panel/shops/3/production/receipts/(\d+)/(corrections|assignment)$#', $chem, $mm)) {
        if (($b['expected_revision'] ?? null) !== ($E['plan'] ?? 7)) { return $conflit('REVISION_CONFLICT'); }
        $i = null;
        foreach ($R as $k => $r) { if ($r['id'] === $mm[1]) { $i = $k; } }
        if ($i === null) { return [404, ['success' => false, 'description' => 'NOT_FOUND']]; }
        if ($mm[2] === 'assignment') { $R[$i]['id_cycle_line'] = (string) $b['id_cycle_line']; }
        else { $R[$i]['corrected_quantity'] = number_format((float) $b['corrected_quantity'], 4, '.', ''); }
        $E['rec'][$date] = $R; $E['jour']++; $E['mvt']++; bancPrdEtat($E);
        return [200, ['success' => true, 'data' => ['day_revision' => $E['jour']]]];
    }
    if ($chem === '/panel/shops/3/production/closing' || preg_match('#^/panel/shops/3/production/closing/(\d+)/corrections$#', $chem)) {
        $W = bancPrdClotureEspace($date, $E)['closing'];
        $corr = $chem !== '/panel/shops/3/production/closing';
        if ($corr && ($b['expected_closing_revision'] ?? null) !== $W['closing_revision']) { return $conflit('CLOSING_REVISION_CONFLICT'); }
        if (!$corr && ($W['unallocated_receipts'] !== [] || count((array) ($b['execution_exceptions'] ?? [])) !== count($W['execution_gaps']))) { return [422, ['success' => false, 'description' => 'invalid']]; }
        $k = $corr ? ['corrected_counted_quantity', 'corrected_keep_quantity', 'corrected_new_waste_quantity'] : ['counted_quantity', 'keep_quantity', 'new_waste_quantity'];
        $X = [];
        foreach ((array) $b['lines'] as $l) {
            if (abs((float) $l[$k[0]] - (float) $l[$k[1]] - (float) $l[$k[2]]) > 0.00005) { return [422, ['success' => false, 'description' => 'invalid']]; }
            $X[(string) $l['id_product']] = ['counted' => $l[$k[0]], 'keep' => $l[$k[1]], 'waste' => $l[$k[2]]];
        }
        $E['clot'][$date] = ['id' => $W['id_closing'] ?? '93001', 'revision' => $W['closing_revision'] + 1, 'at' => gmdate('Y-m-d\TH:i:s\Z'), 'lines' => $X];
        $E['jour']++; bancPrdEtat($E);
        return [200, ['success' => true, 'data' => ['id_closing' => $E['clot'][$date]['id'], 'closing_revision' => $E['clot'][$date]['revision'], 'day_revision' => $E['jour']]]];
    }
    return [404, ['success' => false, 'description' => 'NOT_FOUND']];
}

function bancPrdBinaire(string $chem, bool $magasin): ?array
{
    // Lot 4 : l'analyse de planification (PDF) et le planogramme brut (CSV) de TF Buddy, FICTIFS.
    if ($chem === '/shops/3/reports/sales/production-planning/products/pdf') { return [200, bancAchPdf('Banc TF Buddy : analyse de planification'), 'application/pdf']; }
    if ($chem === '/shops/3/production/raw-planogram/csv') { return [200, "date;heure;produit;quantite\n" . date('Y-m-d') . ";08:00;Croissant;12\n", 'text/csv']; }
    if ($chem !== '/panel/shops/3/production/weekly-template/pdf') { return null; }
    if (!$magasin) { return [401, '', 'text/plain']; }
    return [200, bancAchPdf('Banc TF Buddy : liste de production'), 'application/pdf'];
}

/** Le TF Buddy simulé du menu Production : [code, corps] ou null si la route n'est pas la sienne. */
function bancProduction(string $m, string $chem, array $Q, $b, bool $magasin): ?array
{
    if (!preg_match('#^/(panel/shops/3/production/(weekly-template|physical-returns|tracking/workspace|receipts|waste|closing|sales/retry|events)|shops/3/production-reconciliation)#', $chem)) { return null; }
    if (!$magasin) { return [401, ['status' => 401, 'error' => 'INVALID_TOKEN']]; }
    $E = bancPrdEtat();
    $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($Q['date'] ?? $b['date'] ?? '')) ? (string) ($Q['date'] ?? $b['date']) : date('Y-m-d');
    $P = bancPrdProduits();
    if ($m !== 'GET') { bancPrdNote($m, $chem, $b); }
    if ($m === 'GET' && $chem === '/panel/shops/3/production/weekly-template') {
        $L = [];
        foreach ($P as $id => $p) {
            $x = $E['modele'][$id];
            $L[] = ['id_product' => $id, 'name' => $p['name'], 'weekdays' => $x['weekdays'], 'overrides' => (object) $x['overrides'], 'revision' => $x['revision'],
                'is_mandatory_assortment' => $x['mandatory'], 'is_seasonal' => $x['seasonal'], 'shelf_life_category' => $p['duree'], 'category_name' => $p['cat'],
                'sector_name' => BANC_PRD_SECTEURS[bancPrdSecteur($p['cat'])], 'sector_id' => bancPrdSecteur($p['cat']), 'id_category' => $p['idcat'],
                'category_groups' => [['id' => bancPrdGroupe($p['cat'])]], 'availability_periods' => bancPrdPeriodes($id, $p['cat'])];
        }
        // Les filtres du panel (production-weekly-template.js : model.filters), ajoutés le 04/12/2026 (FICTIFS).
        $cats = [];
        foreach ($P as $p) { $cats[$p['idcat']] = ['id' => $p['idcat'], 'name' => $p['cat'], 'group_ids' => [bancPrdGroupe($p['cat'])]]; }
        $F = ['category_groups' => array_map(static fn ($k, $v) => ['id' => $k, 'name' => $v], array_keys(BANC_PRD_GROUPES), BANC_PRD_GROUPES), 'categories' => array_values($cats),
            'sectors' => array_map(static fn ($k, $v) => ['id' => $k, 'name' => $v], array_keys(BANC_PRD_SECTEURS), BANC_PRD_SECTEURS),
            'availability_periods' => [['id' => 1, 'name' => 'Toute l’année'], ['id' => 2, 'name' => 'Hiver']]];
        return [200, ['success' => true, 'data' => ['shop_id' => 3, 'week' => $date, 'products' => $L, 'events' => bancPrdEvenements($date), 'filters' => $F, 'batch_size' => 20]]];
    }
    if ($m === 'GET' && $chem === '/panel/shops/3/production/weekly-template/statistics') {
        $ids = array_filter(array_map('intval', explode(',', (string) ($Q['products'] ?? ''))));
        $L = [];
        foreach ($ids as $id) {
            if (!isset($P[$id])) { continue; }
            $W = [];
            for ($i = 1; $i <= 7; $i++) {
                $ech = [];
                for ($s = 1; $s <= 6; $s++) { if (($id + $i + $s) % 9 !== 0) { $ech[] = ['date' => date('Y-m-d', strtotime($date . ' -' . (7 * $s) . ' days')), 'quantity' => (string) bancPrdN($id, $i * 10 + $s, 0, 18)]; } }
                $moy = $ech === [] ? null : round(array_sum(array_column($ech, 'quantity')) / count($ech), 2);
                $W[$i] = ['average' => $moy, 'suggested' => $moy === null ? null : (int) ceil($moy * 1.1), 'observed_days' => count($ech), 'expected_days' => 6, 'samples' => $ech];
            }
            $EV = [];
            foreach (bancPrdEvenements($date) as $e) { $q = bancPrdN($id, 77, 4, 26); $EV[$e['event_date']] = ['average' => $q, 'suggested' => (int) ceil($q * 1.15), 'observed_days' => 1, 'expected_days' => 1, 'samples' => [['date' => $e['comparison_date'], 'quantity' => (string) $q]]]; }
            $L[] = ['id_product' => $id, 'weekdays' => $W, 'events' => (object) $EV];
        }
        return [200, ['success' => true, 'data' => ['shop_id' => 3, 'products' => $L]]];
    }
    if ($m === 'PUT' && preg_match('#^/panel/shops/3/production/weekly-template/products/(\d+)$#', $chem, $mm)) {
        $id = (int) $mm[1];
        if (!isset($E['modele'][$id])) { return [404, ['success' => false, 'description' => 'NOT_FOUND']]; }
        if ((int) ($b['expected_revision'] ?? -1) !== $E['modele'][$id]['revision']) { return [409, ['success' => false, 'description' => 'REVISION_CONFLICT']]; }
        if ($E['modele'][$id]['mandatory'] && array_filter((array) $b['weekdays'], static fn ($q) => $q === null || $q < 1) !== []) { return [422, ['success' => false, 'description' => 'PRODUCTION_MANDATORY_MINIMUM']]; }
        $E['modele'][$id]['weekdays'] = array_values($b['weekdays']);
        foreach ((array) ($b['overrides'] ?? []) as $o) { if ($o['quantity'] === null) { unset($E['modele'][$id]['overrides'][$o['date']]); } else { $E['modele'][$id]['overrides'][$o['date']] = (int) $o['quantity']; } }
        $E['modele'][$id]['revision']++;
        bancPrdEtat($E);
        return [200, ['success' => true, 'data' => ['shop_id' => 3, 'id_product' => $id, 'revision' => $E['modele'][$id]['revision']]]];
    }
    if ($m === 'GET' && $chem === '/shops/3/production-reconciliation') { return [200, ['success' => true, 'data' => ['data' => bancPrdRapprochement($date, $E)]]]; }
    if ($m === 'POST' && $chem === '/shops/3/production-reconciliation/approve') {
        $R = bancPrdRapprochement($date, $E);
        if (($b['version'] ?? '') !== $R['version']) { return [409, ['success' => false, 'data' => $R]]; }
        $par = [];
        foreach ($R['lines'] as $l) { $par[$l['product_id']] = $l; }
        $A = [];
        foreach ((array) $b['lines'] as $l) {
            $x = $par[$l['product_id']] ?? null;
            $cible = (float) $l['confirmed_quantity'] + (!empty($l['recounted_now']) ? 0 : (float) ($x['subsequent_quantity'] ?? 0));
            $A[] = ['product_id' => $l['product_id'], 'confirmed_quantity' => number_format((float) $l['confirmed_quantity'], 4, '.', ''), 'reason' => $l['reason'] ?? null,
                'adjustment_quantity' => number_format($cible - (float) ($x['current_quantity'] ?? 0), 4, '.', ''), 'counted_at_utc' => $x['counted_at_utc'] ?? null];
        }
        $E['approuve'][$date] = ['approved_by' => ['id' => 1203, 'name' => 'Équipe Gosselies'], 'approved_at' => gmdate('Y-m-d\TH:i:s\Z'), 'lines' => $A];
        bancPrdEtat($E);
        return [200, ['success' => true, 'data' => bancPrdRapprochement($date, $E)]];
    }
    if ($m === 'GET' && $chem === '/panel/shops/3/production/physical-returns/sales') { return [200, ['success' => true, 'data' => bancPrdVentes($date, $E, isset($Q['cursor']) ? (string) $Q['cursor'] : null)]]; }
    if ($m === 'GET' && $chem === '/panel/shops/3/production/tracking/workspace') {
        $V = bancPrdVentes($date, $E);
        $L = array_map(static fn ($id) => bancPrdStock((int) $id, $date, $E), array_keys($P));
        return [200, ['success' => true, 'data' => ['shop_id' => 3, 'date' => $date, 'settings' => ['shop_id' => 3], 'readiness' => bancPrdPret(),
            'plans' => bancPrdPlan($date, $E), 'events' => bancPrdJournal($date, $E, null),
            'tracking' => ['day_revision' => $E['jour'], 'plan_revision' => $E['plan'] ?? 7, 'as_of' => gmdate('Y-m-d\TH:i:s\Z'), 'today' => date('Y-m-d'),
                'day_status' => isset($E['clot'][$date]) ? 'closed' : 'open', 'lines' => $L], 'physical_return_sales' => $V]]];
    }
    if ($m === 'GET' && $chem === '/panel/shops/3/production/events') { return [200, ['success' => true, 'data' => ['shop_id' => 3, 'date' => $date, 'events' => bancPrdJournal($date, $E, (string) ($Q['cursor'] ?? ''))]]]; }
    if ($m === 'GET' && $chem === '/panel/shops/3/production/closing/workspace') { return [200, ['success' => true, 'data' => bancPrdClotureEspace($date, $E)]]; }
    if ($m !== 'GET' && preg_match('#^/panel/shops/3/production/(waste|receipts|closing|sales/retry)#', $chem)) { return bancPrdRegistreEcrire($m, $chem, $b, $date, $E); }
    if ($m === 'POST' && $chem === '/panel/shops/3/production/physical-returns') {
        if ((int) ($b['expected_day_revision'] ?? -1) !== $E['jour']) { return [409, ['success' => false, 'description' => 'DAY_REVISION_CONFLICT']]; }
        $V = bancPrdVentes($date, $E, null, true);
        $s = null;
        foreach ($V['sales'] as $x) { if ($x['sale_movement_id'] === ($b['sale_movement_id'] ?? '')) { $s = $x; } }
        if ($s === null || (float) $b['quantity'] > (float) $s['remaining_quantity']) { return [422, ['success' => false, 'description' => 'RETURN_QUANTITY_EXCEEDED']]; }
        $live = bancPrdStock((int) $s['id_product'], $date, $E);
        if ($live['current_stock'] !== ($b['expected_stock'] ?? null) || $live['last_movement_id'] !== ($b['expected_last_movement_id'] ?? null)) { return [409, ['success' => false, 'description' => 'STOCK_CONFLICT']]; }
        $E['retours'][$date][] = ['sale_movement_id' => $s['sale_movement_id'], 'id_product' => $s['id_product'], 'quantity' => $b['quantity'], 'disposition' => $b['disposition'], 'reason' => $b['reason']];
        $E['jour']++; $E['mvt']++;
        bancPrdEtat($E);
        $apres = bancPrdStock((int) $s['id_product'], $date, $E);
        return [200, ['success' => true, 'data' => ['shop_id' => 3, 'date' => $date, 'sale_movement_id' => $s['sale_movement_id'], 'quantity' => number_format((float) $b['quantity'], 4, '.', ''),
            'disposition' => $b['disposition'], 'reason' => $b['reason'], 'actor' => ['id' => 1203], 'day_revision' => $E['jour'], 'replayed' => false,
            'inventory' => ['id_product' => $s['id_product'], 'id_product_movement' => (string) $E['mvt'], 'stock_before' => $live['current_stock'], 'stock_after' => $apres['current_stock'], 'last_movement_id' => $apres['last_movement_id']]]]];
    }
    return [404, ['success' => false, 'description' => 'NOT_FOUND']];
}
