<?php
/**
 * Wyślij dzień par les vrais services (ShippingService, ShippingController), sur une base jetable copiée de la structure
 * de TFB_TEST_SOURCE_DB ; données fictives, cennik de la boutique remplacé, aucun appel réseau. Sans base : SKIPPED.
 * 1. Palettes : seules celles prêtes et pas encore parties, la même liste sur WZ, CMR, WDT et au changement de statut.
 * 2. Rien à expédier, partie bloquée, client sans numéro VAT : refus clair, rien d'écrit.
 * 3. Même clé d'écran : mêmes documents, une seule fois, aussi avec deux demandes au même instant.
 * 4. Numéro de WDT : semaine et année ISO de la date d'expédition, suffixe /2, doublons anciens tolérés.
 * 5. Cennik de la boutique injoignable, vide ou incomplet : rien sans confirmation, choix gardé sur l'expédition ; prix à
 *    trois décimales arrondis avant les totaux ; total de l'en-tête = somme des lignes.
 * 6. Commandes en retard : « jedzie teraz » dans le WDT, « już wyjechało » seulement fermées.
 * 7. Retours : même clé, rien à envoyer, cartons partis une seule fois. 8. Poids au gramme sur le WZ.
 *
 *   php tests/shipping_day_documents_test.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Controllers\Web\Shipping\ShippingController;
use App\Exceptions\CustomException;
use App\Models\Client\PriceList\PriceListItemModel;
use App\Repositories\Shipping\ShipmentRequestRepository;
use App\Services\Client\PriceList\ExternalPriceListService;
use App\Services\Shipping\ShippingService;
use App\Services\Workshop\Migration\MigrationRunner;

ini_set('error_log', '/dev/null');
$connect = function (string $db = ''): PDO {
    $dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
    return new PDO($dsn . ($db !== '' ? ';dbname=' . $db : '') . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
};

/** Cennik de la boutique : liste, exception, et compteur d'appels. */
final class ShopPriceStub extends ExternalPriceListService
{
    public array $prices = [];
    public ?string $error = null;
    public int $calls = 0;
    public int $sleep = 0;
    public function __construct() {}
    public function getPriceListForClientByDate($clientId, $date = null)
    {
        $this->calls++;
        if ($this->sleep) sleep($this->sleep);
        if ($this->error !== null) throw new CustomException($this->error, 'errors', 404);
        return array_map(fn($id) => new PriceListItemModel(['id_product' => $id, 'sku' => $id, 'product_name' => 'P' . $id, 'price_net' => $this->prices[$id],
            'vat_rate' => 6, 'package_size' => 1, 'package_unit' => 'szt', 'is_active' => 1, 'valid_from' => '2026-01-01']), array_keys($this->prices));
    }
}
$container = function (PDO $pdo, ShopPriceStub $shop): DI\Container {
    $b = new DI\ContainerBuilder();
    $b->useAutowiring(true);
    $b->addDefinitions([PDO::class => $pdo, ExternalPriceListService::class => $shop,
        App\Services\Communication\SmtpTransport::class => new class implements App\Services\Communication\SmtpTransport {
            public function send(array $account, string $to, string $subject, string $body, string $messageId, array $attachments = [], ?string $footer = null): string { throw new RuntimeException('Aucun e-mail dans ce test.'); }
        }]);
    return $b->build();
};

// Second processus de l'essai « deux demandes au même instant ».
if (($argv[1] ?? '') === 'worker') {
    $shop = new ShopPriceStub();
    $shop->prices = [1 => 10.0, 2 => 20.0];
    $shop->sleep = 1;
    try { echo 'id=' . $container($connect($argv[2]), $shop)->get(ShippingService::class)->insertNewShipping(json_decode($argv[3], true)); }
    catch (Throwable $e) { echo 'refus=' . $e->getMessage(); }
    exit(0);
}

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
try { $pdo = $connect(); } catch (PDOException $e) { echo "shipping_day_documents_test: SKIPPED (pas de base)\n"; exit(0); }
$source = getenv('TFB_TEST_SOURCE_DB') ?: '';
if ($source === '' || !preg_match('/^\w+$/', $source)) { echo "shipping_day_documents_test: SKIPPED (TFB_TEST_SOURCE_DB)\n"; exit(0); }
$db = 'fx_wdt_shipping_day';
$pdo->exec("DROP DATABASE IF EXISTS {$db}"); $pdo->exec("CREATE DATABASE {$db} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
try {
    foreach ($pdo->query("SHOW FULL TABLES FROM {$source} WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec("CREATE TABLE {$db}.`{$t}` LIKE {$source}.`{$t}`");
    $pdo = $connect($db);
    $pdo->exec("SET SESSION sql_mode = CONCAT(@@sql_mode, ',STRICT_TRANS_TABLES')");
    foreach (['296_shipment_requests.sql', '297_wz_unit_weight.sql'] as $file) for ($i = 0; $i < 2; $i++) {
        foreach (MigrationRunner::splitStatements((string) file_get_contents(dirname(__DIR__) . '/migrations/tfb/' . $file)) as $sql) $pdo->exec($sql);
    }
    $all = fn(string $sql) => $pdo->query($sql)->fetchAll();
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
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    $row('erp_company_data', ['id' => 1]);
    $creds = json_encode(['secret' => str_repeat('ab', 32), 'webhooks_base_url' => 'https://shop.example.invalid/']);
    foreach ([11 => null, 12 => null, 13 => null, 14 => null, 15 => null, 21 => 'SHOPUID0000000000000000021', 22 => 'SHOPUID0000000000000000022'] as $id => $uid) {
        $row('customer', ['id' => $id, 'company' => 'Klient ' . $id, 'tax_number' => 'BE0000000' . $id, 'franchisee_uid' => $uid, 'credentials' => $uid ? $creds : null, 'default_currency' => 'EUR', 'active' => 1]);
    }
    $row('carrier', ['id' => 1, 'name' => 'Transport Test', 'active' => 1]);
    $row('carrier_vehicle', ['id' => 1, 'id_carrier' => 1, 'regis_num' => 'TEST 001']);
    $row('final_product', ['id' => 1, 'name' => 'Bułka testowa', 'weight' => 85, 'ppc' => 7, 'standard_price' => 11.5, 'active' => 1]);
    $row('final_product', ['id' => 2, 'name' => 'Chleb testowy', 'weight' => 400, 'ppc' => 10, 'standard_price' => 25, 'active' => 1]);
    $row('final_product', ['id' => 3, 'name' => 'Tarta bez ceny', 'weight' => 100, 'ppc' => 1, 'standard_price' => 0, 'active' => 1]);
    $carton = 0;
    $pallet = function (int $customer, string $day, int $status, array $products) use ($row, &$carton): int {
        $id = $row('palets_delivery', ['client' => 'x', 'delivery_date' => $day, 'status' => $status, 'id_customer' => $customer]);
        foreach ($products as $product => $n) for ($i = 0; $i < $n; $i++) {
            $row('carton_stock', ['id_carton' => ++$carton, 'id_product' => $product, 'date_add' => '2026-11-20']);
            $row('carton_pallet_connection', ['id_palet' => $id, 'id_carton' => $carton]);
        }
        return $id;
    };
    $order = fn(int $customer, string $day, array $products, array $extra = []): int => (function () use ($row, $customer, $day, $products, $extra) {
        $id = $row('customer_order', $extra + ['id_customer' => $customer, 'expected_shipping_date' => $day, 'status' => 1, 'reference' => '', 'create_order_date' => '2026-11-01 10:00:00']);
        foreach ($products as $p => $n) $row('customer_order_product', ['id_order' => $id, 'id_product' => $p, 'quantity_carton' => $n, 'purchase_price' => 10]);
        return $id;
    })();
    $shop = new ShopPriceStub();
    $c = $container($pdo, $shop);
    $service = $c->get(ShippingService::class);
    $input = fn(int $customer, string $day, array $more = []) => $more + ['id_customer' => $customer, 'shipping_date' => $day, 'id_carrier' => 1, 'id_carrier_vehicle' => 1, 'id_carrier_sec' => '-1'];
    $try = function (array $data) use ($service) { try { return (int) $service->insertNewShipping($data); } catch (CustomException $e) { return $e; } };
    $said = fn($r) => $r instanceof CustomException ? $r->getMessage() : 'id ' . $r;
    $docs = fn() => $one('SELECT COUNT(*) FROM document_wz') . '/' . $one('SELECT COUNT(*) FROM document_cmr') . '/' . $one('SELECT COUNT(*) FROM document_wdt') . '/' . $one('SELECT COUNT(*) FROM shipment_log');
    $wdtOf = fn(int $shipment) => $all("SELECT w.* FROM shipment_log s JOIN document_wdt w ON w.id = s.id_wdt WHERE s.id = {$shipment}")[0];
    $cartons = fn(string $table, string $col, int $id) => (int) $one("SELECT COALESCE(SUM(quantity), 0) FROM {$table} WHERE {$col} = {$id}");

    // 1. Palettes
    $day = '2026-11-24';
    $p1 = $pallet(11, $day, 2, [1 => 3, 2 => 1]); $open = $pallet(11, $day, 1, [1 => 5]); $gone = $pallet(11, $day, 3, [2 => 4]);
    $o1 = $order(11, $day, [1 => 3, 2 => 1]);
    $first = $try($input(11, $day));
    $check(is_int($first), 'expédition créée (' . $said($first) . ')');
    $log = $all("SELECT * FROM shipment_log WHERE id = {$first}")[0];
    $wdt = $wdtOf($first);
    $check($cartons('document_wz_product', 'id_document_wz', (int) $log['id_wz']) === 4 && $cartons('document_wdt_product', 'id_document_wdt', (int) $log['id_wdt']) === 4
        && $cartons('document_cmr_packages', 'id_document_cmr', (int) $log['id_cmr']) === 4, 'WZ, CMR et WDT : les 4 cartons de la palette prête, ni la palette en préparation ni celle déjà partie');
    $check(trim($wdt['palette_nums']) === (string) $p1, 'numéros de palettes : ' . $wdt['palette_nums']);
    $check((int) $one("SELECT status FROM palets_delivery WHERE id_palet = {$open}") === 1, 'la palette en préparation le reste');
    $check((int) $one("SELECT status FROM palets_delivery WHERE id_palet = {$p1}") === 3 && (int) $one("SELECT id_wdt FROM customer_order WHERE id = {$o1}") === (int) $wdt['id'], 'palette partie, commande dans le WDT');
    $check($wdt['total_net'] === '59.50' && (float) $one("SELECT SUM(total_net) FROM document_wdt_product WHERE id_document_wdt = {$wdt['id']}") === 59.5, 'en-tête = lignes : 3 × 11,50 + 25,00 = 59,50');
    $pdo->exec("UPDATE palets_delivery SET status = 2 WHERE id_palet = {$open}");
    $preview = $c->get(App\Repositories\Shipping\PaletDeliveryRepository::class)->getPendingProductsPreview($day, 11);
    $check(array_map(fn($r) => [(int) $r['id_product'], (int) $r['quantity_ordered'], (int) $r['quantity_scanned']], $preview) === [[1, 0, 5]],
        'aperçu : ni commande déjà dans un WDT, ni palettes parties ' . json_encode($preview));
    $second = $try($input(11, $day));
    $w2 = $wdtOf((int) $second);
    $check(is_int($second) && $cartons('document_wdt_product', 'id_document_wdt', (int) $w2['id']) === 5, 'seconde expédition du jour : seulement la palette restée');

    // 2. Refus clairs, rien d'écrit
    $before = $docs();
    $r = $try($input(11, $day));
    $check($r instanceof CustomException && $r->getCode() === 409 && str_contains($r->getMessage(), 'już wyjechały') && str_contains($r->getMessage(), '#' . $second), 'plus rien à expédier : ' . $said($r));
    $r = $try($input(12, $day));
    $check($r instanceof CustomException && str_contains($r->getMessage(), 'nie ma gotowych palet'), 'aucune palette : ' . $said($r));
    $pallet(12, $day, 2, []);
    $r = $try($input(12, $day));
    $check($r instanceof CustomException && str_contains($r->getMessage(), 'żadnego kartonu'), 'palette vide : ' . $said($r));
    $pallet(12, $day, 2, [1 => 1]);
    $hold = $row('n_qc_hold', ['id_final_product' => 1, 'lot_code' => 'L-TEST-1', 'label_from' => '2026-11-19', 'label_to' => '2026-11-21', 'reason' => 'test', 'held_at' => '2026-11-20 10:00:00']);
    $r = $try($input(12, $day));
    $check($r instanceof CustomException && str_contains($r->getMessage(), 'L-TEST-1') && str_contains($r->getMessage(), 'Bułka testowa'), 'partie bloquée par la qualité : ' . $said($r));
    $pdo->exec("UPDATE n_qc_hold SET released_at = NOW() WHERE id = {$hold}");
    $pdo->exec('UPDATE customer SET tax_number = NULL WHERE id = 12');
    $r = $try($input(12, $day));
    $check($r instanceof CustomException && str_contains($r->getMessage(), 'numeru VAT'), 'client sans numéro VAT : ' . $said($r));
    $pdo->exec("UPDATE customer SET tax_number = 'BE000000012' WHERE id = 12");
    $check($docs() === $before && (int) $one("SELECT COUNT(*) FROM palets_delivery WHERE id_customer = 12 AND status = 2") === 2, 'aucun document après les refus');
    $r = $try($input(12, '24.11.2026'));
    $check($r instanceof CustomException && $r->getCode() === 422, 'date illisible refusée');

    // 3. Clé de l'écran
    $key = 'ecran-test-0123456789';
    $a = $try($input(12, $day, ['request_key' => $key]));
    $before = $docs();
    $b = $try($input(12, $day, ['request_key' => $key]));
    $check(is_int($a) && $a === $b && $docs() === $before, 'même clé : la même expédition, aucun second document');
    $r = $try($input(13, $day, ['request_key' => $key]));
    $check($r instanceof CustomException && $r->getCode() === 409, 'même clé pour un autre client : refus');
    $state = fn($k, int $customer = 12) => $service->requestState('shipment', $customer, $day, $k);
    $check($state($key)['state'] === 'created' && $state($key)['id'] === $a, 'après coupure : l\'écran retrouve l\'expédition');
    $s = $state('inconnue-0123456789ab');
    $check($s['state'] === 'none' && $s['others'][0]['id'] === $a, 'clé inconnue : rien créé avec elle, l\'autre expédition du jour est montrée');
    $other = $connect($db);
    (new ShipmentRequestRepository($other))->exclusive('shipment', 12, $day, function () use ($check, $state) { $check($state('inconnue-0123456789ab')['state'] === 'running', 'création en cours ailleurs : « running »'); });
    foreach (['a même clé' => ['meme-cle-0123456789', 'meme-cle-0123456789'], 'b clés différentes' => ['cle-un-0123456789', 'cle-deux-0123456789']] as $case => $keys) {
        $d = $case[0] === 'a' ? '2026-11-25' : '2026-11-26';
        $pallet(21, $d, 2, [1 => 2]);
        $procs = [];
        foreach ($keys as $i => $k) $procs[] = proc_open([PHP_BINARY, __FILE__, 'worker', $db, json_encode($input(21, $d, ['request_key' => $k]))], [1 => ['pipe', 'w']], $pipes[$i]);
        $answers = array_map(fn($p) => stream_get_contents($p[1]), $pipes);
        foreach ($procs as $p) proc_close($p);
        $n = (int) $one("SELECT COUNT(*) FROM shipment_log WHERE id_customer = 21 AND shipment_date = '{$d}'");
        sort($answers);
        $check($n === 1 && ($case[0] === 'a' ? $answers[0] === $answers[1] && str_starts_with($answers[0], 'id=') : str_starts_with($answers[0], 'id=') && str_contains($answers[1], 'już wyjechały')),
            'deux demandes au même instant, ' . substr($case, 2) . ' : une seule expédition ' . json_encode($answers, JSON_UNESCAPED_UNICODE));
    }

    // 4. Numéro
    $num = function (string $d, int $customer = 14) use ($pallet, $try, $input, $wdtOf, $said) { $pallet($customer, $d, 2, [1 => 1]); $r = $try($input($customer, $d)); return is_int($r) ? $wdtOf($r)['doc_num'] : $said($r); };
    $check(($n = $num('2026-12-15')) === '20265114', "semaine 51 de 2026, client 14 : {$n}");
    $check(($n = $num('2026-12-16')) === '20265114/2' && ($n3 = $num('2026-12-17')) === '20265114/3', 'même semaine : /2 puis /3');
    $check(($n = $num('2027-01-02')) === '20265314', "2 janvier 2027 = semaine ISO 53 de 2026 : {$n}");
    $check(($n = $num('2027-01-04')) === '20270114', "4 janvier 2027 = semaine 1 : {$n}");
    foreach ([1, 2] as $x) $row('document_wdt', ['doc_num' => '20271014', 'id_customer' => 14, 'total_weight' => '0', 'palette_nums' => '', 'total_net' => '0']);
    $check(($n = $num('2027-03-10')) === '20271014/2', "doublon ancien laissé tel quel, le nouveau prend /2 : {$n}");
    $check((int) $one("SELECT COUNT(*) - COUNT(DISTINCT doc_num) FROM n_wdt_number") === 0 && (int) $one("SELECT COUNT(*) FROM document_wdt WHERE doc_num = '20271014'") === 2, 'numéros donnés uniques, anciens documents intacts');

    // 5. Cennik de la boutique
    $d = '2026-12-01';
    $pallet(22, $d, 2, [1 => 3, 2 => 2]);
    $before = $docs();
    foreach (['POLLING_PRICELIST_ERROR' => 'unreachable', 'INVALID_SECRET' => 'access'] as $error => $reason) {
        $shop->error = $error;
        $r = $try($input(22, $d));
        $check($r instanceof CustomException && $r->getCode() === 409 && ($r->getErrors()['code'] ?? '') === 'SHOP_PRICES_UNCONFIRMED' && $r->getErrors()['reason'] === $reason
            && array_column($r->getErrors()['products'], 'price', 'id_product') == [1 => 11.5, 2 => 25.0], "cennik ({$reason}) : confirmation demandée avec les prix de la fiche — " . $said($r));
    }
    $shop->error = null;
    $shop->prices = [1 => 0.0];
    $check(($r = $try($input(22, $d))) instanceof CustomException && $r->getErrors()['reason'] === 'empty', 'liste sans prix utilisable : ' . $said($r));
    $shop->prices = [1 => 10.005];
    $r = $try($input(22, $d));
    $check($r instanceof CustomException && $r->getErrors()['reason'] === 'missing' && array_column($r->getErrors()['products'], 'id_product') === [2], 'un produit absent : seulement celui-là à confirmer');
    $check(($r = $try($input(22, $d, ['confirm_stored_prices' => [1]]))) instanceof CustomException && ($r->getErrors()['code'] ?? '') === 'SHOP_PRICES_UNCONFIRMED', 'confirmation d\'un autre produit : ne suffit pas');
    $check($docs() === $before, 'aucun document sans confirmation');
    $ok = $try($input(22, $d, ['confirm_stored_prices' => [2]]));
    $w = $wdtOf((int) $ok);
    $lines = $all("SELECT id_product, price_carton, total_net FROM document_wdt_product WHERE id_document_wdt = {$w['id']} ORDER BY id_product");
    $check(is_int($ok) && $lines == [['id_product' => 1, 'price_carton' => '10.01', 'total_net' => '30.03'], ['id_product' => 2, 'price_carton' => '25.00', 'total_net' => '50.00']] && $w['total_net'] === '80.03',
        'prix de la boutique arrondi puis multiplié (10,005 → 10,01 × 3 = 30,03), prix de la fiche confirmé, en-tête 80,03 ' . json_encode($lines));
    $req = $all("SELECT price_source, price_reason, stored_price_products FROM n_shipment_request WHERE kind = 'shipment' AND id_shipment = {$ok}")[0];
    $check($req === ['price_source' => 'stored', 'price_reason' => 'missing', 'stored_price_products' => '[2]'], 'choix gardé sur l\'expédition ' . json_encode($req));
    $pallet(22, '2026-12-02', 2, [3 => 1]);
    $r = $try($input(22, '2026-12-02', ['confirm_stored_prices' => [3]]));
    $check($r instanceof CustomException && str_contains($r->getMessage(), 'Tarta bez ceny') && ($r->getErrors()['code'] ?? '') === '', 'aucun prix nulle part : pas de facture à 0,00 — ' . $said($r));

    // 6. Commandes en retard
    $d = '2026-12-08';
    $pallet(13, $d, 2, [1 => 4]);
    $today = $order(13, $d, [1 => 1]); $now = $order(13, '2026-12-01', [1 => 3]); $past = $order(13, '2026-11-30', [2 => 1]); $foreign = $order(14, '2026-12-01', [1 => 1]);
    $r = $try($input(13, $d, ['late_ship_ids' => [$now, $foreign], 'late_order_ids' => [$past, $now]]));
    $w = $wdtOf((int) $r);
    $st = fn(int $id) => $all("SELECT status, id_wdt FROM customer_order WHERE id = {$id}")[0];
    $check($st($today) == $st($now) && (int) $st($now)['id_wdt'] === (int) $w['id'] && (int) $st($now)['status'] === 3, '« jedzie teraz » : commande en retard dans le WDT, en transport');
    $check((int) $st($past)['status'] === 3 && $st($past)['id_wdt'] === null, '« już wyjechało » : fermée sans WDT');
    $check((int) $st($foreign)['status'] === 1, 'commande d\'un autre client intacte');
    $delivered = $c->get(App\Services\Client\Order\OrderFulfilmentService::class)->markDelivered($d, 13, 'test');
    $check(in_array($now, $delivered, true) && (int) $st($now)['status'] === 2, 'livraison confirmée : la commande en retard se termine aussi');

    // 7. Retours
    foreach ([1, 1, 2] as $p) { $row('carton_stock', ['id_carton' => ++$carton, 'id_product' => $p]); $row('carton_stock_complaint', ['id_carton' => $carton, 'shipping_date' => $day, 'id_customer' => 15, 'status' => 1]); }
    $rk = 'zwrot-0123456789abcd';
    $z = (int) $service->insertNewComplaint($input(15, $day, ['request_key' => $rk]));
    $check($z > 0 && (int) $service->insertNewComplaint($input(15, $day, ['request_key' => $rk])) === $z && (int) $one('SELECT COUNT(*) FROM complaint_shipping_log') === 1, 'retour envoyé deux fois avec la même clé : un seul WZ + CMR');
    try { $service->insertNewComplaint($input(15, $day)); $check(false, 'retour déjà parti refusé'); } catch (CustomException $e) { $check($e->getCode() === 409, 'retour déjà parti : ' . $e->getMessage()); }
    $check($service->requestState('return', 15, $day, $rk)['id'] === $z, 'après coupure : le retour est retrouvé');

    // 8. Poids : 85 g par pièce, 7 pièces, 3 cartons = 1,785 kg
    $wz = $all("SELECT weight_unit, weight_total FROM document_wz_product WHERE id_document_wz = {$log['id_wz']} AND id_product = 1")[0];
    $check($wz === ['weight_unit' => '0.085', 'weight_total' => '1.79'], 'WZ : 0,085 kg la pièce, 1,79 kg au total ' . json_encode($wz));

    // Réponses du contrôleur
    $ctl = $c->get(ShippingController::class);
    $refused = new ReflectionMethod($ctl, 'creationRefused');
    $refused->setAccessible(true);
    $res = $refused->invoke($ctl, new CustomException("INSERT_FAILED: SQLSTATE[23000]: SELECT secret", 'errors', 500));
    $check($res->getStatusCode() === 500 && !str_contains((string) $res->getContent(), 'SQLSTATE') && str_contains(json_decode((string) $res->getContent(), true)['message'], 'nie powstały'), 'panne : phrase claire, pas de texte SQL');
    $res = $refused->invoke($ctl, new CustomException('Zdanie.', 'errors', 409, ['code' => 'SHOP_PRICES_UNCONFIRMED', 'products' => []]));
    $check($res->getStatusCode() === 409 && json_decode((string) $res->getContent(), true)['code'] === 'SHOP_PRICES_UNCONFIRMED', 'refus : code et données pour l\'écran');
} catch (Throwable $e) {
    $check(false, get_class($e) . ' ' . $e->getMessage() . ' ' . basename($e->getFile()) . ':' . $e->getLine());
} finally {
    $connect()->exec("DROP DATABASE IF EXISTS {$db}");
}
echo $fail ? "shipping_day_documents_test: {$fail} FAIL\n" : "shipping_day_documents_test: OK\n";
exit($fail ? 1 : 0);
