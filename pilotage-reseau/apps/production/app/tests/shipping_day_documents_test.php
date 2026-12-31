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
 * 9. Prix corrigé sur le WDT : ligne, en-tête et dokument różnic ; KSeF rejeté modifiable, accepté non.
 * 10. Gratuits jamais réclamés dans le dokument różnic ; proforma payée après l'expédition : document recalculé, sauf écart déjà réglé.
 * 12. Second départ du jour : compté dans le dokument różnic du premier ; proforma payée en partie, trop-perçu, paiement annulé.
 * 11. Montant des e-mails (WDT et facture) = total du PDF.
 * 7. Retours : même clé, rien à envoyer, cartons partis une seule fois ; zamiennik planifié une seule fois. 8. Poids au gramme sur le WZ.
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
    $input = fn(int $customer, string $day, array $more = []) => $more + ['allow_no_order' => true, 'id_customer' => $customer, 'shipping_date' => $day, 'id_carrier' => 1, 'id_carrier_vehicle' => 1, 'id_carrier_sec' => '-1'];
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
    $check((int) $one("SELECT status FROM palets_delivery WHERE id_palet = {$open}") === 1 && $service->openPallets(11, $day) === [$open], 'la palette en préparation le reste, et l\'assistant la signale');
    $check((int) $one("SELECT status FROM palets_delivery WHERE id_palet = {$p1}") === 3 && (int) $one("SELECT id_wdt FROM customer_order WHERE id = {$o1}") === (int) $wdt['id'], 'palette partie, commande dans le WDT');
    $check($wdt['total_net'] === '59.50' && (float) $one("SELECT SUM(total_net) FROM document_wdt_product WHERE id_document_wdt = {$wdt['id']}") === 59.5, 'en-tête = lignes : 3 × 11,50 + 25,00 = 59,50');
    $pdo->exec("UPDATE palets_delivery SET status = 2 WHERE id_palet = {$open}");
    $preview = $c->get(App\Repositories\Shipping\PaletDeliveryRepository::class)->getPendingProductsPreview($day, 11);
    $check(array_map(fn($r) => [(int) $r['id_product'], (int) $r['quantity_ordered'], (int) $r['quantity_scanned']], $preview) === [[1, 0, 5]],
        'aperçu : ni commande déjà dans un WDT, ni palettes parties ' . json_encode($preview));
    $second = $try($input(11, $day));
    $w2 = $wdtOf((int) $second);
    $check(is_int($second) && $cartons('document_wdt_product', 'id_document_wdt', (int) $w2['id']) === 5, 'seconde expédition du jour : seulement la palette restée');

    // Avis après la création (e-mail avec le WZ pour un client hors réseau, file de la boutique pour un franchisé)
    $check($service->lastShipmentMail() !== null, 'client hors réseau : e-mail avec le WZ examiné après la création ' . json_encode($service->lastShipmentMail(), JSON_UNESCAPED_UNICODE));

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

    $svcZip = $c->get(App\Services\Shipping\ComplaintDocumentService::class);
    foreach (['WZ_PRINT_COUNT', 'CMR_PRINT_COUNT'] as $n) defined($n) || define($n, 1);
    $check(($n = $svcZip->generateDocumentsInOneFile($z)['filename']) === 'DOKUMENTY_DOSTAWY_ZWROT_' . $day . '_Klient 15.pdf', 'fichier du retour : nom du client — ' . $n);

    // Zamiennik : 20 pièces en attente, cartons de 7 → 3 au plus, une seule fois
    $complaints = $c->get(App\Services\Client\Complaint\ComplaintService::class);
    $pend = $row('complaint_product_pending', ['id_customer' => 15, 'id_final_product' => 1, 'pending_product_qty' => 20]);
    $plan = function (array $data) use ($complaints, $pend): string { try { $complaints->realise($pend, $data); return 'ok'; } catch (CustomException $e) { return $e->getMessage(); } };
    $check(str_contains($r = $plan(['carton_qty' => '4', 'shipping_date' => '2026-12-20']), 'najwyżej 3'), 'plus de cartons que le besoin : ' . $r);
    $check($plan(['carton_qty' => '0', 'shipping_date' => '2026-12-20']) !== 'ok' && $plan(['carton_qty' => '1', 'shipping_date' => 'jutro']) !== 'ok', 'quantité ou date illisible : refus');
    $check($plan(['carton_qty' => '3', 'shipping_date' => '2026-12-20']) === 'ok' && str_contains($r = $plan(['carton_qty' => '3', 'shipping_date' => '2026-12-20']), 'już zaplanowany')
        && (int) $one('SELECT SUM(carton_qty) FROM complaint_product_to_send_log') === 3, 'formulaire envoyé deux fois : une seule ligne à produire — ' . $r);

    // Domówienie d'une boutique : pas de clé « reference », l'écran le dit
    $d = '2026-12-14';
    $pallet(21, $d, 2, [1 => 1]);
    $sup = $order(21, $d, [1 => 1], ['supplement_order_key' => 'SUPP-TEST-1', 'reference' => '']);
    $shop->error = null; $shop->prices = [1 => 10.0];
    $r = $try($input(21, $d));
    $check(($service->lastShopNotices()[0]['code'] ?? '') === 'SUPPLEMENT_NOT_ANNOUNCED' && $service->lastShopNotices()[0]['id_order'] === $sup, 'domówienie : absence d\'avis dite, ' . $said($r) . ' ' . json_encode($service->lastShopNotices(), JSON_UNESCAPED_UNICODE));

    // Commande de la boutique (clé « reference ») : mise en file une seule fois, demande rejouée comprise
    $d = '2026-12-16';
    $pallet(21, $d, 2, [1 => 1]);
    $ref = $order(21, $d, [1 => 1], ['reference' => 'ORD-TEST-1']);
    $kk = 'boutique-0123456789';
    $first21 = $try($input(21, $d, ['request_key' => $kk]));
    $n1 = $service->lastShopNotices();
    $again = $try($input(21, $d, ['request_key' => $kk]));
    $check($n1 == [['id_order' => $ref, 'status' => 'queued', 'code' => null]] && $again === $first21 && $service->lastShopNotices() == $n1 && (int) $one("SELECT COUNT(*) FROM webhook_outbox_shipments WHERE id_order = {$ref}") === 1,
        'boutique : un avis en file, pas deux ' . json_encode($n1, JSON_UNESCAPED_UNICODE));

    // 8. Poids : 85 g par pièce, 7 pièces, 3 cartons = 1,785 kg
    $wz = $all("SELECT weight_unit, weight_total FROM document_wz_product WHERE id_document_wz = {$log['id_wz']} AND id_product = 1")[0];
    $check($wz === ['weight_unit' => '0.085', 'weight_total' => '1.79'], 'WZ : 0,085 kg la pièce, 1,79 kg au total ' . json_encode($wz));

    // 9. Correction d'un prix
    $wdtSvc = $c->get(App\Services\Document\WDTService::class);
    $fix = function (int $wdt, int $product, array $data) use ($wdtSvc) { try { return $wdtSvc->updateProduct($wdt, $product, $data); } catch (Throwable $e) { return $e; } };
    $lines = fn(int $wdt) => $all("SELECT id_product, quantity, price_carton, total_net FROM document_wdt_product WHERE id_document_wdt = {$wdt} ORDER BY id");
    $sum = fn(int $wdt) => $one("SELECT SUM(total_net) FROM document_wdt_product WHERE id_document_wdt = {$wdt}");
    $wid = (int) $wdt['id'];
    $r = $fix($wid, 1, ['price_carton' => '12,345', 'old_price' => '11.50', 'quantity' => 99, 'id_product' => 2, 'total_net' => 1]);
    $check(is_array($r) && $r['total_net'] === '62.05' && $r['warning'] === null && $lines($wid)[1]['total_net'] . '|' . $lines($wid)[1]['quantity'] !== '1|99' && $sum($wid) === '62.05' && $one("SELECT total_net FROM document_wdt WHERE id = {$wid}") === '62.05',
        'prix 12,345 → 12,35 × 3 + 25 = 62,05 : lignes et en-tête, rien d\'autre ne change ' . json_encode($lines($wid)));
    $check($one("SELECT invoiced_total_amount FROM document_order_shipping_difference_products WHERE id_document_order_shipping_difference = {$log['id_diff']} AND id_product = 1") === '94.55',
        'dokument różnic recalculé : 3 cartons à 12,35 et les 5 du second départ du jour à 11,50');
    $check(($r = $fix($wid, 1, ['price_carton' => '9', 'old_price' => '11.50'])) instanceof CustomException && $r->getCode() === 409, 'ancien prix périmé (second onglet) : refus');
    foreach (['', 'abc', '-1', null, [1], '1e5'] as $bad) $check($fix($wid, 1, ['price_carton' => $bad]) instanceof CustomException, 'prix refusé : ' . json_encode($bad));
    foreach (['ready' => true, 'failed' => true, 'rejected' => true, 'submitted' => false, 'processing' => false, 'accepted' => false] as $status => $open) {
        $pdo->exec("DELETE FROM ksef_submission"); $row('ksef_submission', ['id_document_wdt' => $wid, 'id_shipment_log' => $first, 'status' => $status, 'environment' => 'production', 'invoice_xml' => 'x']);
        $check(is_array($fix($wid, 1, ['price_carton' => '12.35'])) === $open && $wdtSvc->isLockedForEditing($wid) === !$open, "KSeF {$status} : " . ($open ? 'modifiable' : 'verrouillé'));
        if ($status === 'ready') $check($one('SELECT status FROM ksef_submission') === 'failed', 'XML préparé avant la correction : ne part plus tel quel');
    }
    $pdo->exec('DELETE FROM ksef_submission');
    $page = $wdtSvc->getProductsByIdWdt($wid);
    $check(count($page) === 2 && array_sum(array_column($page, 'quantity')) == 4, 'page des prix : une ligne par produit et prix');

    // 10. Gratuits, proforma payée plus tard
    $proforma = function (int $customer, string $status, array $products) use ($row): int {
        $id = $row('document_proforma', ['id_customer' => $customer, 'status' => $status, 'doc_num' => 'PRO-' . $customer . '-' . $status]);
        foreach ($products as $p => [$n, $total]) $row('document_proforma_product', ['id_proforma' => $id, 'id_product' => $p, 'product_name' => 'P' . $p, 'quantity' => $n, 'total_price_net' => $total]);
        return $id;
    };
    $diffOf = fn(int $shipment) => $all("SELECT p.id_product, p.quantity_ordered, p.ordered_total_amount, p.invoiced_quantity, p.invoiced_total_amount FROM shipment_log s JOIN document_order_shipping_difference_products p ON p.id_document_order_shipping_difference = s.id_diff WHERE s.id = {$shipment} ORDER BY p.id_product");
    $due = fn(int $shipment) => round(array_sum(array_map(fn($r) => $r['invoiced_total_amount'] - $r['ordered_total_amount'], $diffOf($shipment))), 2);
    $d = '2026-12-09';
    $pallet(13, $d, 2, [1 => 14, 2 => 2]);
    $order(13, $d, [1 => 10], ['id_proforma' => $proforma(13, 'paid', [1 => [10, 115.0]])]);
    $order(13, $d, [1 => 4, 2 => 2], ['is_freebie' => 1]);
    $free = $try($input(13, $d));
    $check(is_int($free) && $due($free) === 0.0 && $wdtOf($free)['total_net'] === '211.00', 'produits gratuits : rien à payer, le WDT garde sa règle (211,00) ' . json_encode($diffOf((int) $free)));
    $pallet(13, '2026-12-10', 2, [1 => 11]);
    $order(13, '2026-12-10', [1 => 10], ['id_proforma' => $proforma(13, 'paid', [1 => [10, 115.0]])]);
    $order(13, '2026-12-10', [1 => 4], ['is_freebie' => 1]);
    $check($due((int) $try($input(13, '2026-12-10'))) === 0.0, '3 cartons gratuits restés à l\'usine : pas de remboursement non plus');
    $text = function (int $shipment) use ($c, $one): string {
        $f = tempnam(sys_get_temp_dir(), 'dif');
        file_put_contents($f, $c->get(App\Services\Document\OrderShippingDifferenceService::class)->generateDocumentPDF((int) $one("SELECT id_diff FROM shipment_log WHERE id = {$shipment}"))['file_string']);
        $t = (string) shell_exec('pdftotext -layout ' . escapeshellarg($f) . ' - 2>/dev/null'); unlink($f);
        return preg_replace('/\s+/u', ' ', $t);
    };
    $hasText = trim((string) shell_exec('command -v pdftotext')) !== '';
    if ($hasText) $check(str_contains($t = $text($free), 'Produits offerts') && str_contains($t, 'Bułka testowa × 4') && str_contains($t, 'Aucun montant'), 'PDF : gratuits nommés, rien à payer');
    $d = '2026-12-11';
    $pallet(13, $d, 2, [2 => 2]);
    $late = $proforma(13, 'issued', [2 => [2, 50.0]]);
    $order(13, $d, [2 => 2], ['id_proforma' => $late]);
    $u = (int) $try($input(13, $d));
    $check($due($u) === 50.0, 'proforma pas encore payée : règle actuelle (50,00)');
    if ($hasText) $check(str_contains($text($u), 'PRO-13-issued') && str_contains($text($u), 'une seule fois'), 'PDF : payer une seule fois');
    $check($c->get(App\Services\Document\ProformaService::class)->markPaid($late) && $due($u) === 0.0, 'proforma payée : dokument różnic recalculé tout seul');
    $pdo->exec("UPDATE document_proforma SET status = 'issued' WHERE id = {$late}");
    $pdo->exec("UPDATE document_order_shipping_difference_products SET ordered_total_amount = 7 WHERE id_document_order_shipping_difference = (SELECT id_diff FROM shipment_log WHERE id = {$u})");
    $row('n_shipping_issue', ['source' => 'difference', 'id_difference' => (int) $one("SELECT id_diff FROM shipment_log WHERE id = {$u}"), 'id_customer' => 13, 'status' => 'done']);
    $check($c->get(App\Services\Document\ProformaService::class)->markPaid($late) && $diffOf($u)[0]['ordered_total_amount'] === '7.00', 'écart déjà réglé dans la file : inchangé');

    // 12. Second départ du jour, sommes reçues
    $issues = $c->get(App\Services\Shipping\ShippingIssueService::class);
    $repo = $c->get(App\Repositories\Shipping\Difference\OrderShippingDifferenceProductRepository::class);
    $pay = $c->get(App\Services\Finances\PaymentsDayService::class);
    $context = $c->get(App\Services\Communication\PaymentReminderContextService::class);
    $diffId = fn(int $shipment) => (int) $one("SELECT id_diff FROM shipment_log WHERE id = {$shipment}");
    $case = function (int $shipment) use ($all, $issues, $diffId, $one) {
        $issues->sync(new DateTimeImmutable('2026-12-20'));
        $id = $one('SELECT id FROM n_shipping_issue WHERE id_difference = ' . $diffId($shipment));
        foreach ($issues->overview('all', false, null)['items'] as $i) if ($i['id'] === (int) $id) return [$i['status'], $i['amount']];
        return null;
    };
    $d = '2026-12-14';
    $order(15, $d, [1 => 4, 2 => 3], ['id_proforma' => $proforma(15, 'paid', [1 => [4, 46.0], 2 => [3, 75.0]])]);
    $pallet(15, $d, 2, [1 => 4]);
    $s1 = (int) $try($input(15, $d));
    $check($due($s1) === -75.0 && $case($s1) === ['open', -75.0], 'premier départ : le pain manque, 75,00 à rendre');
    $pallet(15, $d, 2, [2 => 3]);
    $s2 = (int) $try($input(15, $d));
    $check($due($s1) === 0.0 && $diffOf($s2) === [], 'second départ du jour : compté dans le premier document ' . json_encode([$diffOf($s1), $diffOf($s2)]));
    $check($case($s1) === ['done', 0.0] && $case($s2) === null, 'file : plus rien à rendre, cas fermé tout seul');
    $n1 = $wdtOf($s1)['doc_num']; $n2 = $wdtOf($s2)['doc_num'];
    if ($hasText) $check(str_contains($text($s1), 'aussi les produits de la facture ' . $n2) && str_contains($text($s2), 'document d\'écarts de la facture ' . $n1) && str_contains($text($s2), 'Aucun montant'), 'PDF : les deux lettres renvoient l\'une à l\'autre, aucune ne demande d\'argent');
    $r = $fix((int) $wdtOf($s2)['id'], 2, ['price_carton' => '26', 'old_price' => '25.00']);
    $check(is_array($r) && $r['warning'] === null && $due($s1) === 3.0 && $case($s1) === ['open', 3.0], 'prix corrigé sur le second WDT : le premier document suit, le cas revient ' . json_encode($r));
    // Écart du premier déjà réglé : le second départ garde son propre montant, et il est dans la file.
    $d = '2026-12-15';
    $order(15, $d, [2 => 2], ['id_proforma' => $proforma(15, 'paid', [2 => [2, 50.0]])]);
    $pallet(15, $d, 2, [2 => 1]);
    $s1 = (int) $try($input(15, $d));
    $check($case($s1) === ['open', -25.0], 'un carton manque');
    $pdo->exec("UPDATE n_shipping_issue SET status = 'done', decision = 'refund' WHERE id_difference = " . $diffId($s1));
    $pallet(15, $d, 2, [2 => 1]);
    $s2 = (int) $try($input(15, $d));
    $check($due($s1) === -25.0 && $case($s2) === ['open', 25.0], 'remboursement déjà fait : le carton parti ensuite est à payer ' . json_encode($case($s2)));

    // Seconds départs d'avant la migration 307 : deux documents et deux cas ; le recalcul réunit tout dans le premier.
    $d = '2026-12-18';
    $order(15, $d, [1 => 10], ['id_proforma' => $proforma(15, 'paid', [1 => [10, 115.0]])]);
    $pallet(15, $d, 2, [1 => 6]); $s1 = (int) $try($input(15, $d));
    $pallet(15, $d, 2, [1 => 5]); $s2 = (int) $try($input(15, $d));
    $pdo->exec('DELETE FROM document_order_shipping_difference_products WHERE id_document_order_shipping_difference IN (' . $diffId($s1) . ', ' . $diffId($s2) . ')');
    $settle = new App\Services\Document\DifferenceSettlementService($repo);
    foreach ([$s1, $s2] as $s) $repo->storeSettlement($diffId($s), 0.0, null);
    foreach ([$s1, $s2] as $s) $settle->storeForWdt($diffId($s), (int) $wdtOf($s)['id'], true);
    $check($case($s1) === ['open', -46.0] && $case($s2) === ['open', 57.5], 'anciens départs séparés : deux cas ' . json_encode([$case($s1), $case($s2)]));
    $fix((int) $wdtOf($s2)['id'], 1, ['price_carton' => '12', 'old_price' => '11.50']);
    $check($case($s1) === ['open', 14.0] && ($case($s2)[0] ?? null) === 'done', 'prix corrigé : tout est dans le premier document, le cas du second se ferme ' . json_encode([$case($s1), $case($s2)]));

    // Proforma payée en partie : PDF, e-mail et file demandent le reste.
    $paid = fn(int $id, float $amount, bool $over = false) => $pay->markPaid([['id' => $id, 'amount' => $amount, 'paid_on' => '2026-12-16', 'over' => $over]], '2026-12-16', null);
    $d = '2026-12-16';
    $pf = $proforma(15, 'issued', [1 => [10, 115.0]]);
    $order(15, $d, [1 => 10], ['id_proforma' => $pf]);
    $pallet(15, $d, 2, [1 => 10]);
    $check($paid($pf, 100.0)['partial'] === [$pf => 15.0], 'wpłata częściowa 100 z 115');
    $s = (int) $try($input(15, $d));
    $asked = fn(int $shipment) => $context->forDifference($diffId($shipment))['difference_amount'];
    $check($asked($s) === 15.0 && $case($s) === null, 'e-mail : 15,00 et non 115,00 (' . $asked($s) . ') ; la proforma elle-même porte la relance');
    if ($hasText) $check(str_contains($text($s), '100,00 €') && str_contains($text($s), 'différence de 15,00 €'), 'PDF : reçu 100,00, reste 15,00');
    $check($paid($pf, 5.0)['partial'] === [$pf => 10.0] && $asked($s) === 10.0, 'nouvel acompte après le départ : le document suit');
    $last = (int) $one("SELECT MAX(id) FROM n_proforma_payment WHERE id_proforma = {$pf}");
    $pay->cancelPayment($last, null);
    $check($asked($s) === 15.0, 'acompte annulé : le document suit aussi');
    $check($paid($pf, 15.0)['paid'] === 1 && $asked($s) === 0.0 && $repo->settlementOf($diffId($s))['received'] === 0.0, 'payée en entier : rien à demander');
    $c->get(App\Services\Document\ProformaPaidService::class)->unmark($pf, null, 'client_orders');
    $check($asked($s) === 115.0, 'retour à « wystawiona » : tout est de nouveau à payer (' . $asked($s) . ')');

    // Tant que la proforma n'est pas payée, elle seule demande l'argent : aucun cas en double dans Płatności dnia.
    $d = '2026-12-19';
    $pf = $proforma(14, 'issued', [1 => [10, 115.0]]);
    $order(14, $d, [1 => 10], ['id_proforma' => $pf]);
    $paid($pf, 60.0);
    $pallet(14, $d, 2, [1 => 5]); $s = (int) $try($input(14, $d));
    $check($asked($s) === -2.5 && $case($s) === null, 'acompte 60 de 115, 57,50 partis : pas de remboursement tant que 55,00 restent dus ' . json_encode($case($s)));
    $pallet(14, $d, 2, [1 => 4]); $try($input(14, $d));
    $check($asked($s) === 43.5 && $case($s) === null, 'le reste part : la proforma demande les 55,00, pas la file ' . json_encode($case($s)));
    $paid($pf, 55.0);
    $check($case($s) === ['open', -11.5], 'proforma payée : l\'écart réel (un carton non parti) entre dans la file ' . json_encode($case($s)));
    $pay->cancelPayment((int) $one("SELECT MAX(id) FROM n_proforma_payment WHERE id_proforma = {$pf}"), null);
    $check(($case($s)[0] ?? null) === 'done' && str_contains((string) $one('SELECT note FROM n_shipping_issue WHERE id_difference = ' . $diffId($s)), 'proforma'), 'paiement annulé : le cas se ferme, la proforma attend de nouveau');
    $paid($pf, 55.0);
    $check($case($s) === ['open', -11.5], 'payée de nouveau : le cas revient ' . json_encode($case($s)));

    // Lettre automatique partie entre les deux départs : le cas reste visible jusqu'à la lettre corrigée.
    $letter = function (int $shipment) use ($c, $diffId): int {
        $x = $c->get(App\Services\Communication\MailEventSource::class)->context('difference_issued', ['id' => $diffId($shipment)]);
        return $c->get(App\Services\Communication\OutgoingMessageService::class)->queue(['message_type' => 'delivery_difference', 'template' => [], 'recipient' => 'client@example.invalid', 'subject' => 'x', 'body' => 'x',
            'variables' => $x['variables'], 'id_customer' => $x['id_customer'], 'links' => $x['links'], 'created_by' => 'automat:DIFFERENCE_TO_CLIENT']);
    };
    $notice = fn(int $shipment): ?string => array_column($issues->overview('all', false, null)['items'], 'letter_outdated', 'id_difference')[$diffId($shipment)] ?? null;
    foreach (['cas pas encore dans la file' => false, 'cas déjà dans la file' => true] as $label => $seen) {
        $d = $seen ? '2026-12-21' : '2026-12-20';
        $order(14, $d, [1 => 4, 2 => 3], ['id_proforma' => $proforma(14, 'paid', [1 => [4, 46.0], 2 => [3, 75.0]])]);
        $pallet(14, $d, 2, [1 => 4]); $s = (int) $try($input(14, $d));
        if ($seen) $check($case($s) === ['open', -75.0], '75,00 à rendre');
        $letter($s);
        if ($seen) $check($case($s) === ['open', -75.0] && $notice($s) === null, 'lettre juste : pas d\'avertissement');
        $pallet(14, $d, 2, [2 => 3]); $try($input(14, $d));
        $check($case($s) === ['open', 0.0] && str_contains((string) $notice($s), 'zwrot 75,00 €') && str_contains((string) $notice($s), 'teraz jest : 0,00 €'), $label . ' : la lettre promet 75,00 qui ne sont plus dus, le cas reste à décider ' . json_encode([$case($s), $notice($s)], JSON_UNESCAPED_UNICODE));
        $check(in_array($diffId($s), array_map(fn($x) => (int) $one("SELECT id_difference FROM n_shipping_issue WHERE id = {$x['id']}"), array_filter($pay->data('2026-12-20')['differences'], fn($x) => ($x['letter'] ?? null) !== null)), true), $label . ' : dit aussi dans Płatności dnia');
        $letter($s);
        $check($case($s) === ['done', 0.0] && $notice($s) === null, $label . ' : lettre corrigée partie, le cas se ferme tout seul');
    }
    // Un paiement après la lettre ne la rend pas fausse.
    $d = '2026-12-22';
    $pf = $proforma(14, 'issued', [1 => [10, 115.0]]);
    $order(14, $d, [1 => 10], ['id_proforma' => $pf]);
    $pallet(14, $d, 2, [1 => 10]); $s = (int) $try($input(14, $d));
    $letter($s); $paid($pf, 115.0);
    $check($asked($s) === 0.0 && $case($s) === null, 'somme demandée puis payée : aucun cas ' . json_encode($case($s)));

    // Commande réduite sous la somme déjà payée : le trop-perçu suit la nouvelle proforma jusqu'au dokument różnic.
    $d = '2026-12-17';
    $old = $proforma(15, 'issued', [1 => [10, 115.0]]);
    $paid($old, 80.0);
    $new = $proforma(15, 'issued', [1 => [4, 46.0]]);
    $order(15, $d, [1 => 4], ['id_proforma' => $new]);
    $ps = $c->get(App\Services\Document\ProformaPaidService::class);
    $ps->movePayments($old, $new);
    $check($ps->surplus($new) === 34.0 && str_contains($ps::surplusText(34.0), '34,00 €'), 'trop-perçu calculé : ' . $ps->surplus($new));
    $row34 = array_values(array_filter($pay->data('2026-12-17')['differences'], fn($x) => $x['kind'] === 'surplus'));
    $check(count($row34) === 1 && $row34[0]['amount'] === -34.0, 'Płatności dnia : le trop-perçu est montré avant le départ ' . json_encode($row34));
    $pdo->exec("UPDATE n_proforma_payment SET paid_on = '2026-09-01' WHERE id_proforma = {$new}");
    $row('n_proforma_payment', ['id_proforma' => $new, 'paid_on' => '2026-12-17', 'amount' => 5]);
    $check(array_column(array_filter($pay->data('2026-12-17')['differences'], fn($x) => $x['kind'] === 'surplus'), 'amount') === [-39.0], 'wpłata sprzed 90 dni liczy się w nadpłacie, gdy ostatnia jest świeża');
    $pdo->exec("DELETE FROM n_proforma_payment WHERE id_proforma = {$new} AND amount = 5"); $pdo->exec("UPDATE n_proforma_payment SET paid_on = '2026-12-16' WHERE id_proforma = {$new}");
    $pallet(15, $d, 2, [1 => 4]);
    $s = (int) $try($input(15, $d));
    $check($case($s) === ['open', -34.0] && $asked($s) === -34.0, 'après le départ : 34,00 à rendre dans la file ' . json_encode($case($s)));
    $check(!array_filter($pay->data('2026-12-17')['differences'], fn($x) => $x['kind'] === 'surplus'), 'compté une seule fois dans Płatności dnia');
    if ($hasText) $check(str_contains($text($s), 'remboursons le montant suivant : 34,00 €'), 'PDF : 34,00 à rendre');

    // 13. Palettes d'un jour sans commande (déplacée après la palettisation) : rien sans confirmation, ou la commande déplacée part maintenant.
    $orderRepo = $c->get(App\Repositories\Client\Order\OrderRepository::class);
    $moved = $order(13, '2026-12-30', [1 => 3]); $stray = $pallet(13, '2026-12-28', 2, [1 => 3]); $gratis = $order(13, '2026-12-31', [3 => 1], ['is_freebie' => 1]);
    $check($orderRepo->palletsWithoutOrder(13, '2026-12-28') === [$stray], 'palettes restées à l\'ancienne date : trouvées pour l\'avertissement');
    $orderService = $c->get(App\Services\Client\Order\OrderService::class);
    $check(str_contains((string) $orderService->palletsLeftBehind(['id_customer' => 13, 'expected_shipping_date' => '2026-12-28'], '2026-12-30'), '#' . $stray)
        && $orderService->palletsLeftBehind(['id_customer' => 13, 'expected_shipping_date' => '2026-12-28'], '2026-12-28') === null, 'commande déplacée : l\'écran dit que les palettes ne le sont pas');
    $before = $docs();
    $r = $try($input(13, '2026-12-28', ['allow_no_order' => false]));
    $check($r instanceof CustomException && ($r->getErrors()['code'] ?? '') === 'NO_ORDER' && $docs() === $before && (int) $one("SELECT status FROM palets_delivery WHERE id_palet = {$stray}") === 2, 'aucune commande ce jour : refus, rien d\'écrit (' . $said($r) . ')');
    $r = $try($input(13, '2026-12-28', ['allow_no_order' => false, 'early_ship_ids' => [$moved, 999999]]));
    $check(is_int($r) && $service->ordersInShipment($r) === 1 && (int) $one("SELECT status FROM customer_order WHERE id = {$moved}") === 3 && $one("SELECT DATE(expected_shipping_date) FROM customer_order WHERE id = {$moved}") === '2026-12-30'
        && (int) $one("SELECT status FROM customer_order WHERE id = {$gratis}") === 1, 'commande prévue plus tard : dans ce WDT, « W transporcie » ; l\'autre reste ouverte (' . $said($r) . ')');
    $pallet(13, '2026-12-28', 2, [1 => 1]);
    $r = $try($input(13, '2026-12-28', ['allow_no_order' => false]));
    $check(is_int($r) && $service->ordersInShipment($r) === 0, 'second départ du jour : pas de question (' . $said($r) . ')');
    $pallet(14, '2026-12-28', 2, [1 => 1]);
    $check(is_int($try($input(14, '2026-12-28'))), 'confirmé à l\'écran : WDT sans commande');

    // Palettes d'une commande déplacée, et une autre commande du jour pas encore emballée : la seconde peut rester.
    foreach (['early_ship_ids' => '2027-01-20', 'late_ship_ids' => '2027-01-02'] as $field => $when) {
        $d = $field === 'early_ship_ids' ? '2027-01-12' : '2027-01-13';
        $stay = $order(13, $d, [2 => 1]); $goes = $order(13, $when, [1 => 2]); $pallet(13, $d, 2, [1 => 2]);
        $before = $docs();
        foreach ([[], [999999]] as $ids) {
            $r = $try($input(13, $d, ['allow_no_order' => false, 'exclude_order_ids' => [$stay], $field => $ids]));
            $check($r instanceof CustomException && $r->getCode() === 422 && $docs() === $before, 'aucune commande ne part : refus (' . $said($r) . ')');
        }
        $r = $try($input(13, $d, ['allow_no_order' => false, 'exclude_order_ids' => [$stay], $field => [$goes]]));
        $check(is_int($r) && (int) $one("SELECT status FROM customer_order WHERE id = {$goes}") === 3 && $one("SELECT CONCAT(status, '/', COALESCE(id_wdt, 'sans WDT')) FROM customer_order WHERE id = {$stay}") === '1/sans WDT',
            $field . ' : celle qui part est dans le WDT, celle du jour reste ouverte (' . $said($r) . ')');
    }

    // 11. Montants des e-mails
    $mail = $c->get(App\Services\Communication\DocumentEmailContextService::class);
    $check($mail->forWdt($wid)['variables']['amount']['value'] === '62,05', 'e-mail du WDT : ' . $mail->forWdt($wid)['variables']['amount']['value']);
    $inv = $row('document_invoice', ['id_customer' => 13, 'doc_num' => 'FAC-T']);
    $row('document_invoice_product', ['id_document_invoice' => $inv, 'id_product' => 1, 'product_name' => 'x', 'quantity' => 10, 'single_price' => 10, 'tva_perc' => 5]);
    $check($mail->forInvoice($inv)['variables']['amount']['value'] === '105,00', 'e-mail de la facture : TVA comprise, ' . $mail->forInvoice($inv)['variables']['amount']['value']);
    $check(App\Services\Utils\DocumentLabels::fileName('WDT_2026491/2.pdf') === 'WDT_2026491-2.pdf', 'nom de fichier sans barre oblique');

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
