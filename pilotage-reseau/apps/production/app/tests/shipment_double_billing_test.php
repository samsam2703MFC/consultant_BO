<?php
/**
 * Une palette n'est facturée qu'une fois, par le vrai ShippingService, sur une base jetable copiée de la structure de
 * TFB_TEST_SOURCE_DB ; données fictives, aucun e-mail, aucun appel réseau. Sans base : SKIPPED.
 * 1. Second départ du jour : seulement les palettes prêtes et pas encore parties ; une palette en préparation n'est pas facturée.
 * 2. Palette partie, puis date changée : rien à facturer.
 * 3. Palette déjà facturée, remise « prête » par la tablette : inchangée, elle est laissée de côté et redevient partie ;
 *    avec de nouveaux cartons, ou facturée à un autre client : refus clair, rien d'écrit.
 * 4. Carton déplacé ou scanné deux fois : compté une fois, sur sa dernière palette, sur le WZ comme sur le WDT ; déjà
 *    facturé sur la précédente : avertissement avant l'envoi.
 * 5. Deux demandes au même instant : une seule facture. 6. Boutique franchisée (cennik à part) : mêmes règles.
 * 7. Tablette qui change une palette pendant la création. 8. Palette vidée. 9. Palette vide. 10. Plusieurs clients à la fois.
 * 11. Palette vidée puis remplie. 12. Carton déplacé pendant la création : il attend la fin ; une nouvelle palette n'attend pas.
 *
 *   php tests/shipment_double_billing_test.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Exceptions\CustomException;
use App\Models\Client\PriceList\PriceListItemModel;
use App\Services\Client\PriceList\ExternalPriceListService;
use App\Services\Communication\SmtpTransport;
use App\Services\Shipping\ShippingService;
use App\Services\Workshop\Migration\MigrationRunner;

ini_set('error_log', '/dev/null');
$connect = fn(string $db = ''): PDO => new PDO((getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock') . ($db !== '' ? ';dbname=' . $db : '') . ';charset=utf8mb4',
    getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);

$container = function (PDO $pdo): DI\Container {
    $b = new DI\ContainerBuilder();
    $b->useAutowiring(true);
    $b->addDefinitions([PDO::class => $pdo,
        ExternalPriceListService::class => new class extends ExternalPriceListService {
            public function __construct() {}
            public static ?Closure $during = null;
            public function getPriceListForClientByDate($clientId, $date = null)
            {
                if (self::$during) { $f = self::$during; self::$during = null; $f(); }
                return [new PriceListItemModel(['id_product' => 1, 'sku' => 1, 'product_name' => 'P1', 'price_net' => 10.0, 'vat_rate' => 6, 'package_size' => 1,
                    'package_unit' => 'szt', 'is_active' => 1, 'valid_from' => '2026-01-01'])];
            }
        },
        SmtpTransport::class => new class implements SmtpTransport {
            public function send(array $account, string $to, string $subject, string $body, string $messageId, array $attachments = [], ?string $footer = null): string { throw new RuntimeException('Aucun e-mail dans ce test.'); }
        }]);
    return $b->build();
};
$said = fn($r) => $r instanceof Throwable ? $r->getMessage() : 'id ' . $r;

// Second processus de l'essai « deux demandes au même instant ».
if (($argv[1] ?? '') === 'worker') {
    try { echo 'id=' . $container($connect($argv[2]))->get(ShippingService::class)->insertNewShipping(json_decode($argv[3], true)); }
    catch (Throwable $e) { echo 'refus=' . $e->getMessage(); }
    exit(0);
}

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
try { $pdo = $connect(); } catch (PDOException $e) { echo "shipment_double_billing_test: SKIPPED (pas de base)\n"; exit(0); }
$source = getenv('TFB_TEST_SOURCE_DB') ?: '';
if ($source === '' || !preg_match('/^\w+$/', $source)) { echo "shipment_double_billing_test: SKIPPED (TFB_TEST_SOURCE_DB)\n"; exit(0); }
$db = 'fx_double_billing';
$pdo->exec("DROP DATABASE IF EXISTS {$db}"); $pdo->exec("CREATE DATABASE {$db} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
try {
    foreach ($pdo->query("SHOW FULL TABLES FROM {$source} WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec("CREATE TABLE {$db}.`{$t}` LIKE {$source}.`{$t}`");
    $pdo = $connect($db);
    foreach (['296_shipment_requests.sql', '297_wz_unit_weight.sql'] as $file) {
        $path = dirname(__DIR__) . '/migrations/tfb/' . $file;
        if (is_file($path)) foreach (MigrationRunner::splitStatements((string) file_get_contents($path)) as $sql) $pdo->exec($sql);
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $one = fn(string $sql) => $pdo->query($sql)->fetchColumn();
    // Une ligne avec toutes les colonnes obligatoires remplies d'une valeur neutre.
    $row = function (string $table, array $values) use ($pdo): int {
        foreach ($pdo->query("SHOW COLUMNS FROM {$table}")->fetchAll() as $c) {
            if (array_key_exists($c['Field'], $values) || $c['Null'] === 'YES' || $c['Default'] !== null || str_contains($c['Extra'], 'auto_increment')) continue;
            $values[$c['Field']] = preg_match('/int|decimal|double|float/', $c['Type']) ? 0 : (str_contains($c['Type'], 'date') ? '2026-01-01' : 'x');
        }
        $pdo->prepare("INSERT INTO {$table} (`" . implode('`,`', array_keys($values)) . '`) VALUES (' . implode(',', array_fill(0, count($values), '?')) . ')')->execute(array_values($values));
        return (int) $pdo->lastInsertId();
    };
    $row('erp_company_data', ['id' => 1]);
    foreach ([11, 12, 13, 14, 15, 16, 17, 21] as $id) {
        $row('customer', ['id' => $id, 'company' => 'Klient ' . $id, 'tax_number' => 'BE00000000' . $id, 'default_currency' => 'EUR', 'active' => 1,
            'franchisee_uid' => $id === 21 ? 'SHOPUID0000000000000000021' : null,
            'credentials' => $id === 21 ? json_encode(['secret' => str_repeat('ab', 32), 'webhooks_base_url' => 'https://shop.example.invalid/']) : null]);
    }
    $row('carrier', ['id' => 1, 'name' => 'Transport Test', 'active' => 1]);
    $row('carrier_vehicle', ['id' => 1, 'id_carrier' => 1, 'regis_num' => 'TEST 001']);
    $row('final_product', ['id' => 1, 'name' => 'Bułka testowa', 'weight' => 85, 'ppc' => 7, 'standard_price' => 11.5, 'active' => 1]);
    $carton = 0;
    $add = function (int $pallet, int $n) use ($row, &$carton): array {
        $ids = [];
        for ($i = 0; $i < $n; $i++) {
            $row('carton_stock', ['id_carton' => $ids[] = ++$carton, 'id_product' => 1, 'date_add' => '2026-11-20']);
            $row('carton_pallet_connection', ['id_palet' => $pallet, 'id_carton' => $carton]);
        }
        return $ids;
    };
    $pallet = function (int $customer, string $day, int $status, int $n) use ($row, $add): int {
        $id = $row('palets_delivery', ['client' => 'x', 'delivery_date' => $day, 'status' => $status, 'id_customer' => $customer]);
        $add($id, $n);
        return $id;
    };
    $c = $container($pdo);
    $service = $c->get(ShippingService::class);
    $input = fn(int $customer, string $day) => ['allow_no_order' => true, 'id_customer' => $customer, 'shipping_date' => $day, 'id_carrier' => 1, 'id_carrier_vehicle' => 1, 'id_carrier_sec' => '-1'];
    $ship = function (int $customer, string $day) use ($service, $input) { try { return (int) $service->insertNewShipping($input($customer, $day)); } catch (Throwable $e) { return $e; } };
    $docs = fn() => implode('/', array_map(fn($t) => $one("SELECT COUNT(*) FROM {$t}"), ['document_wz', 'document_cmr', 'document_wdt', 'shipment_log']));
    $status = fn(int $id) => (int) $one("SELECT status FROM palets_delivery WHERE id_palet = {$id}");
    /** Palette → cartons facturés par cette expédition ; le WZ doit dire le même total. */
    $billed = function ($shipment) use ($pdo, $one): array {
        if (!is_int($shipment)) return ['refus' => $shipment->getMessage()];
        $r = array_map('intval', $pdo->query("SELECT p.id_palette, SUM(p.quantity) FROM shipment_log s JOIN document_wdt_product p ON p.id_document_wdt = s.id_wdt WHERE s.id = {$shipment} GROUP BY 1 ORDER BY 1")->fetchAll(PDO::FETCH_KEY_PAIR));
        $wz = (int) $one("SELECT SUM(p.quantity) FROM shipment_log s JOIN document_wz_product p ON p.id_document_wz = s.id_wz WHERE s.id = {$shipment}");
        return $wz === array_sum($r) ? $r : $r + ['WZ' => $wz];
    };
    $refused = fn($r, string ...$words) => $r instanceof CustomException && array_filter($words, fn($w) => !str_contains($r->getMessage(), $w)) === [];
    $doc = fn(int $shipment) => (string) $one("SELECT w.doc_num FROM shipment_log s JOIN document_wdt w ON w.id = s.id_wdt WHERE s.id = {$shipment}");

    // 1. Second départ du jour
    $day = '2026-11-24';
    $a = $pallet(11, $day, 2, 4); $open = $pallet(11, $day, 1, 2);
    $first = $ship(11, $day);
    $check($billed($first) === [$a => 4], 'premier départ : la palette prête seule, pas celle en préparation ' . json_encode($billed($first), JSON_UNESCAPED_UNICODE));
    $check($status($a) === 3 && $status($open) === 1, 'palette partie ; celle en préparation le reste');
    $head = $pdo->query("SELECT w.palette_nums, w.total_net FROM shipment_log s JOIN document_wdt w ON w.id = s.id_wdt WHERE s.id = " . (int) $first)->fetch();
    $check(is_array($head) && trim($head['palette_nums']) === (string) $a && (float) $head['total_net'] === 46.0, 'en-tête du WDT : cette palette, 4 × 11,50 ' . json_encode($head));
    $b = $pallet(11, $day, 2, 3);
    $second = $ship(11, $day);
    $check($billed($second) === [$b => 3], 'second départ du même jour : la nouvelle palette seule ' . json_encode($billed($second), JSON_UNESCAPED_UNICODE));
    $before = $docs();
    $r = $ship(11, $day);
    $check($refused($r, 'już wyjechały') && $docs() === $before, 'même bouton, rien de nouveau : refus, aucun document (' . $said($r) . ')');
    $r = $ship(12, $day);
    $check($refused($r, 'nie ma gotowych palet') && $docs() === $before, 'aucune palette : refus (' . $said($r) . ')');

    // 2. Palette partie, date changée
    $pdo->exec("UPDATE palets_delivery SET delivery_date = '2026-12-01' WHERE id_palet = {$a}");
    $check($ship(11, '2026-12-01') instanceof CustomException && $docs() === $before, 'palette partie dont la date change : rien à facturer');

    // 3. Palette déjà facturée, remise « prête »
    $p = $pallet(13, $day, 2, 4);
    $s1 = $ship(13, $day);
    $pdo->exec("UPDATE palets_delivery SET status = 2 WHERE id_palet = {$p}");
    $check(str_contains($service->obstacles(13, $day)['blocked'] ?? '', $doc($s1)), 'contrôle avant l\'envoi : seule palette, déjà facturée ' . json_encode($service->obstacles(13, $day), JSON_UNESCAPED_UNICODE));
    $check($status($p) === 2, 'le contrôle ne change rien');
    $before = $docs();
    $r = $ship(13, $day);
    $check($refused($r, (string) $p, $doc($s1)) && $docs() === $before && $status($p) === 3, 'inchangée et seule : refus qui nomme la facture, palette de nouveau partie (' . $said($r) . ')');
    $pdo->exec("UPDATE palets_delivery SET status = 2, delivery_date = '2026-11-25' WHERE id_palet = {$p}");
    $q = $pallet(13, '2026-11-25', 2, 5);
    $check(str_contains($service->obstacles(13, '2026-11-25')['warning'] ?? '', $doc($s1)), 'contrôle avant l\'envoi : avertissement quand une autre palette part');
    $s2 = $ship(13, '2026-11-25');
    $check($billed($s2) === [$q => 5] && $status($p) === 3, 'inchangée, avec une autre : seule l\'autre est facturée ' . json_encode($billed($s2), JSON_UNESCAPED_UNICODE));
    $pdo->exec("UPDATE palets_delivery SET status = 2, delivery_date = '2026-11-26' WHERE id_palet = {$p}");
    $new = $add($p, 2); $q = $pallet(13, '2026-11-26', 2, 1);
    $before = $docs();
    $r = $ship(13, '2026-11-26');
    $check($refused($r, (string) $p, $doc($s1), 'nową paletę') && $docs() === $before && $status($p) === 2 && $status($q) === 2, 'cartons ajoutés après la facture : refus, rien d\'écrit (' . $said($r) . ')');
    $check(str_contains($service->obstacles(13, '2026-11-26')['blocked'] ?? '', $doc($s1)), 'contrôle avant l\'envoi : même refus');
    $fresh = $pallet(13, '2026-11-26', 2, 0);
    foreach ($new as $id) $row('carton_pallet_connection', ['id_palet' => $fresh, 'id_carton' => $id]);
    $w = $service->obstacles(13, '2026-11-26');
    $check(!isset($w['blocked']) && !str_contains($w['warning'] ?? '', 'zafakturowane'), 'cartons jamais facturés : pas d\'avertissement à tort ' . json_encode($w, JSON_UNESCAPED_UNICODE));
    $r = $ship(13, '2026-11-26');
    $check($billed($r) === [$q => 1, $fresh => 2], 'nouveaux cartons mis sur une nouvelle palette : tout part, sans refacturer l\'ancienne ' . json_encode($billed($r), JSON_UNESCAPED_UNICODE));
    $pdo->exec("UPDATE palets_delivery SET status = 2, id_customer = 14 WHERE id_palet = {$p}");
    $before = $docs();
    $r = $ship(14, '2026-11-26');
    $p13 = $p;
    $check($refused($r, (string) $p, $doc($s1)) && $docs() === $before && $status($p) === 2, 'facturée à un autre client : refus (' . $said($r) . ')');

    // 4. Carton déplacé, carton scanné deux fois
    $from = $pallet(15, $day, 2, 3); $to = $pallet(15, $day, 2, 1);
    $moved = (int) $one("SELECT MIN(id_carton) FROM carton_pallet_connection WHERE id_palet = {$from}");
    $row('carton_pallet_connection', ['id_palet' => $to, 'id_carton' => $moved]);
    $row('carton_pallet_connection', ['id_palet' => $from, 'id_carton' => $moved + 1]);
    $r = $ship(15, $day);
    $check($billed($r) === [$from => 2, $to => 2], '4 cartons réels : 4 facturés, chacun sur sa dernière palette ' . json_encode($billed($r), JSON_UNESCAPED_UNICODE));
    $check((float) $one("SELECT w.total_net FROM shipment_log s JOIN document_wdt w ON w.id = s.id_wdt WHERE s.id = " . (int) $r) === 46.0, 'en-tête : 4 × 11,50');

    $p = $pallet(17, $day, 2, 3);
    $s1 = $ship(17, $day);
    $q = $pallet(17, '2026-11-25', 2, 1);
    $row('carton_pallet_connection', ['id_palet' => $q, 'id_carton' => $carton - 1]);
    $w = $service->obstacles(17, '2026-11-25');
    $check(!isset($w['blocked']) && str_contains($w['warning'] ?? '', "1 kart. na palecie {$q}, wcześniej paleta {$p} (WDT " . $doc($s1)), 'carton facturé puis mis sur une autre palette : avertissement ' . json_encode($w, JSON_UNESCAPED_UNICODE));

    // 5. Deux demandes au même instant
    $pallet(16, $day, 2, 2);
    $procs = []; $pipes = [];
    foreach ([0, 1] as $i) $procs[] = proc_open([PHP_BINARY, __FILE__, 'worker', $db, json_encode($input(16, $day))], [1 => ['pipe', 'w']], $pipes[$i]);
    $answers = array_map(fn($x) => stream_get_contents($x[1]), $pipes);
    foreach ($procs as $x) proc_close($x);
    sort($answers);
    $check((int) $one('SELECT COUNT(*) FROM shipment_log WHERE id_customer = 16') === 1 && str_starts_with($answers[0], 'id=') && str_contains($answers[1], 'już wyjechały'),
        'deux demandes au même instant : une seule facture ' . json_encode($answers, JSON_UNESCAPED_UNICODE));

    // 6. Boutique franchisée
    $x = $pallet(21, $day, 2, 2); $pallet(21, $day, 1, 6);
    $r1 = $ship(21, $day);
    $y = $pallet(21, $day, 2, 1);
    $r2 = $ship(21, $day);
    $check($billed($r1) === [$x => 2] && $billed($r2) === [$y => 1], 'boutique franchisée : chaque palette une fois ' . json_encode([$billed($r1), $billed($r2)], JSON_UNESCAPED_UNICODE));

    // 7. La tablette remet la palette facturée « prête » pendant la création
    $pdo->exec("UPDATE palets_delivery SET delivery_date = '2026-11-25' WHERE id_palet = {$x}");
    $z = $pallet(21, '2026-11-25', 2, 1);
    $c->get(ExternalPriceListService::class)::$during = function () use ($connect, $db, $x) {
        $tablet = $connect($db);
        $tablet->exec('SET SESSION innodb_lock_wait_timeout = 1');
        try { $tablet->exec("UPDATE palets_delivery SET status = 2 WHERE id_palet = {$x}"); } catch (PDOException) {}
    };
    $r = $ship(21, '2026-11-25');
    $n = (int) $one("SELECT COUNT(DISTINCT id_document_wdt) FROM document_wdt_product WHERE id_palette = {$x}");
    $check($n === 1, 'palette remise prête pendant la création : toujours une seule facture (' . $said($r) . ')');
    $ship(21, '2026-11-25');
    $check((int) $one("SELECT COUNT(DISTINCT id_document_wdt) FROM document_wdt_product WHERE id_palette = {$z}") === 1 && $status($x) === 3, 'essai suivant : l\'autre palette part, la première reste partie');

    // 8. Palette d'un autre client vidée comme demandé : elle ne bloque plus personne
    $q = $pallet(14, '2026-11-26', 2, 0);
    foreach ($pdo->query("SELECT id_carton FROM carton_pallet_connection WHERE id_palet = {$p13}")->fetchAll(PDO::FETCH_COLUMN) as $id) $row('carton_pallet_connection', ['id_palet' => $q, 'id_carton' => $id]);
    $check(!isset($service->obstacles(14, '2026-11-26')['blocked']) && str_contains($service->obstacles(14, '2026-11-26')['warning'] ?? '', 'zafakturowane'), 'consigne suivie : plus de blocage, l\'avertissement reste');
    $r = $ship(14, '2026-11-26');
    $check(is_int($r) && !isset($billed($r)[$p13]), 'la nouvelle palette part, sans l\'ancienne (' . $said($r) . ')');

    // 9. Palette prête mais vide à côté d'une palette facturée : dit avant l'envoi
    $w = $pallet(12, '2026-11-27', 2, 2); $ship(12, '2026-11-27');
    $pdo->exec("UPDATE palets_delivery SET status = 2 WHERE id_palet = {$w}"); $pallet(12, '2026-11-27', 2, 0);
    $check(str_contains($service->obstacles(12, '2026-11-27')['blocked'] ?? '', 'żadnego kartonu'), 'palette vide : refus annoncé avant l\'envoi');

    // 10. Quatre clients au même instant : aucun blocage mutuel
    $refusals = [];
    for ($round = 1; $round <= 4; $round++) {
        $d = sprintf('2026-12-%02d', 10 + $round); $procs = []; $pipes = [];
        foreach ([11, 12, 15, 16] as $cu) { $pallet($cu, $d, 2, 2); $pallet($cu, $d, 2, 1); $pallet($cu, $d, 1, 1); }
        foreach ([11, 12, 15, 16] as $i => $cu) $procs[] = proc_open([PHP_BINARY, __FILE__, 'worker', $db, json_encode($input($cu, $d))], [1 => ['pipe', 'w']], $pipes[$i]);
        foreach ($pipes as $x2) if (str_contains($a2 = stream_get_contents($x2[1]), '1213')) $refusals[] = $a2;
        foreach ($procs as $x2) proc_close($x2);
    }
    $check($refusals === [], 'quatre clients au même instant, 4 fois : aucun « deadlock » ' . json_encode($refusals));

    // 11. Palette facturée, vidée, puis remplie de nouveaux cartons : jamais partie en silence sans facture
    $f = $pallet(11, '2026-11-28', 2, 4); $ship(11, '2026-11-28');
    $g = $pallet(11, '2026-11-28', 2, 0);
    foreach ($pdo->query("SELECT id_carton FROM carton_pallet_connection WHERE id_palet = {$f}")->fetchAll(PDO::FETCH_COLUMN) as $id) $row('carton_pallet_connection', ['id_palet' => $g, 'id_carton' => $id]);
    $donor = $pallet(99, '2026-11-28', 1, 3);
    $pdo->exec("UPDATE carton_pallet_connection SET id_palet = {$f} WHERE id_palet = {$donor}");
    $pdo->exec("UPDATE palets_delivery SET status = 2 WHERE id_palet = {$f}");
    $check(str_contains($service->obstacles(11, '2026-11-28')['warning'] ?? '', "Sprawdź paletę {$f} "), 'palette vidée puis remplie : dit avant l\'envoi');
    $r = $ship(11, '2026-11-28');
    $check(is_int($r) && array_keys($billed($r)) === [$g] && $status($f) === 2, 'seule l\'autre palette part, celle-ci reste prête (' . $said($r) . ')');
    $r = $ship(11, '2026-11-28');
    $check($refused($r, "Sprawdź paletę {$f} ") && $status($f) === 2, 'rien d\'autre à envoyer : le doute reste affiché');

    // 12. Pendant la création, un carton ne change plus de palette ; les autres palettes ne sont pas bloquées
    $repo = $c->get(App\Repositories\Shipping\PaletDeliveryRepository::class);
    $m = $pallet(15, '2026-11-29', 2, 3); $pallet(15, '2026-11-29', 2, 1); $o = $pallet(15, '2026-11-29', 1, 0);
    $carton = (int) $one("SELECT MIN(id_carton) FROM carton_pallet_connection WHERE id_palet = {$m}");
    $tablet = $connect($db); $tablet->exec('SET SESSION innodb_lock_wait_timeout = 1');
    $pdo->beginTransaction();
    $repo->lockReady(15, '2026-11-29', $repo->readyIds(15, '2026-11-29'));
    $moved = true;
    try { $tablet->exec("INSERT INTO carton_pallet_connection (id_palet, id_carton) VALUES ({$o}, {$carton})"); } catch (PDOException) { $moved = false; }
    $added = true;
    try { $tablet->exec("INSERT INTO palets_delivery (id_palet, client, id_customer, delivery_date, status) VALUES (9001, '', 15, '2026-11-29', 1), (9002, '', 16, '2026-11-29', 1)"); } catch (PDOException $e) { $added = false; }
    $pdo->rollBack();
    $check(!$moved && $added, 'carton en attente, nouvelles palettes acceptées ' . json_encode([$moved, $added]));

    // Bilan : aucune palette sur deux factures.
    $check((int) $one('SELECT COUNT(*) FROM (SELECT id_palette FROM document_wdt_product GROUP BY id_palette HAVING COUNT(DISTINCT id_document_wdt) > 1) t') === 0, 'aucune palette sur deux factures');
} finally {
    $connect()->exec("DROP DATABASE IF EXISTS {$db}");
}
echo $fail ? "shipment_double_billing_test: {$fail} échec(s)\n" : "shipment_double_billing_test: OK\n";
exit($fail ? 1 : 0);
