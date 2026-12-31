<?php
declare(strict_types=1);
/*
 * Tablet kierowcy : tablet w trybie « driver » z pojazdem, parowanie, trasa dnia (klient, adres, telefon, palety),
 * start trasy, dostawa (podpis obowiązkowy, zdjęcie), zapis ponowiony bez duplikatu, problem → dzwonek ERP,
 * tablet pracowni odrzucony, ERP : dostawy dnia, PDF potwierdzenia z podpisem, dokumenty dnia ; [310] skan palet (QR + zdjęcie),
 * tryby odbioru (tablet / CMR / nieobecny), temperatura, « Coś nie tak », dokumenty punktu, etykiety palet.
 *
 *   php tests/driver_tablet_test.php
 *
 * Base : TFB_TEST_DSN (défaut mysql:unix_socket=/run/mysqld/mysqld.sock), TFB_TEST_USER (root), TFB_TEST_PASS (vide) ;
 * structures recopiées depuis TFB_TEST_SOURCE_DB (défaut erp). La base erp_driver_test est recréée puis supprimée.
 */
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Core\Api\Workshop\WorkshopApiKernel;
use App\Core\Api\Workshop\WorkshopConfig;
use App\Exceptions\CustomException;
use App\Services\Logistics\CustomerDeliveryInfoService;
use App\Services\Logistics\DriverService;
use App\Services\Workshop\Migration\MigrationRunner;
use Symfony\Component\HttpFoundation\Request;

function expectDrv(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException('FAILED: ' . $message);
}

$dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
$source = getenv('TFB_TEST_SOURCE_DB') ?: 'erp';
$testDb = 'erp_driver_test';
try {
    $pdo = new PDO($dsn . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (PDOException $e) {
    echo "driver_tablet_test: SKIPPED (no database: {$e->getMessage()})\n";
    exit(0);
}

$pdo->exec("DROP DATABASE IF EXISTS {$testDb}");
$pdo->exec("CREATE DATABASE {$testDb} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
try {
    foreach (['user', 'production_sections', 'production_employee', 'final_product', 'product_recipe', 'product_recipe_connection', 'raw_material', 'unit',
                 'customer_order', 'customer_order_product', 'carton_stock', 'document_wdt', 'document_wdt_product', 'communication_template', 'recipe_competency',
                 'customer', 'document_order_shipping_difference', 'carrier', 'carrier_vehicle', 'category_product', 'flattened_recipe_ingredient', 'category_material', 'erp_company_other_settings',
                 'supplier', 'raw_material_price_changelog', 'cost_month', 'cost_month_employee', 'cost_month_fixed_cost', 'cost_month_logistics', 'cost_media_month',
                 'cost_media_section_allocation', 'cost_media_type', 'communication_message', 'communication_message_attachment', 'communication_email_account',
                 'erp_company_data', 'flattened_recipe_recipe', 'product_preparation_type', 'product_recipe_preparation_connection', 'product_recipe_type',
                 'product_recipe_preparation_step', 'product_recipe_prepare_instruction_connection', 'test_product', 'test_product_status', 'test_product_type',
                 'test_product_stage', 'test_product_changelog',
                 'final_product_ppwr_sales_packaging', 'carton_dimension', 'palets_delivery', 'carton_pallet_connection', 'document_cmr', 'document_wz', 'shipment_log', 'app_notification'] as $table) {
        $pdo->exec("CREATE TABLE {$testDb}.{$table} LIKE {$source}.{$table}");
    }
    $pdo->exec("USE {$testDb}");
    $pdo->exec("INSERT INTO user (id, name, surname, displayed_name, email, phone, permission, login, password) VALUES
        (1, 'Anna', 'K', 'Anna K.', 'a@x.test', '1', 0, 'manager', '" . password_hash('Secret-123', PASSWORD_BCRYPT) . "')");
    $pdo->exec("INSERT INTO production_sections (id, name, depreciation, water_cost, power_supply_cost, fuel_cost, other_cost) VALUES (1, 'Piekarnia', 0, 0, 0, 0, 0)");
    (new MigrationRunner($pdo, __DIR__ . '/../migrations/tfb'))->apply();
    $pdo->exec("INSERT INTO n_prod_user_role (id_user, role_code) VALUES (1, 'prod_manager')");

    // Dzień wysyłki : jeden klient z zamówieniem, przypisany do pojazdu ; drugi klient bez dostawy.
    $today = date('Y-m-d');
    $pdo->exec("SET @mode := @@SESSION.sql_mode");
    $pdo->exec("SET SESSION sql_mode = ''");
    $pdo->exec("INSERT INTO carrier (id, name, active) VALUES (1, 'Trans Test', 1)");
    $pdo->exec("INSERT INTO carrier_vehicle (id, id_carrier, regis_num, driver_name, driver_surname, driver_phone) VALUES (5, 1, 'DW 12345', 'Jan', 'Kowal', '+48 600 000 000')");
    $pdo->exec("INSERT INTO n_vehicle (id_carrier_vehicle, pallet_places, active) VALUES (5, 33, 1)");
    $pdo->exec("INSERT INTO customer (id, company, fac_street, fac_street_num, fac_zip, fac_town, fac_country, phone_head, active) VALUES
        (3, 'Boulangerie Test', 'Rue Haute', '12', '1000', 'Bruxelles', 'BE', '+32 2 000 00 00', 1), (4, 'Bez dostawy', '', '', '', 'Gand', 'BE', '', 1)");
    $pdo->exec("INSERT INTO final_product (id, name, id_category, weight, ppc, ppb, bpc, cpl, lpp, cpp, id_section, active) VALUES (500, 'Croissant 70 g', 1, 70, 60, 1, 60, 8, 6, 48, 1, 1)");
    $pdo->exec("INSERT INTO customer_order (id, id_customer, status, expected_shipping_date, create_order_date) VALUES (10, 3, 1, '{$today}', NOW())");
    $pdo->exec("INSERT INTO customer_order_product (id_order, id_product, quantity_carton) VALUES (10, 500, 50)");
    $pdo->exec("INSERT INTO n_shipping_assignment (ship_date, id_customer, id_carrier_vehicle, vehicle_set, tour_set) VALUES ('{$today}', 3, 5, 1, 0)");
    // Palety zeskanowane w magazynie dla klienta 3 (numery palet).
    $pdo->exec("INSERT INTO palets_delivery (id_palet, client, delivery_date, status, id_customer) VALUES (4290, 'Boulangerie Test', '{$today}', 1, 3), (4288, 'Boulangerie Test', '{$today}', 1, 3), (5001, 'Bez dostawy', '{$today}', 1, 4)");
    $pdo->exec("SET SESSION sql_mode = @mode");

    $builder = new DI\ContainerBuilder();
    $builder->addDefinitions([
        PDO::class => $pdo,
        WorkshopConfig::class => new WorkshopConfig(['PRODUCTION_JWT_SECRET' => str_repeat('s', 48), 'API_BASE_URL' => 'https://erp.test']),
        App\Services\Communication\SmtpTransport::class => new class implements App\Services\Communication\SmtpTransport {
            public function send(array $account, string $to, string $subject, string $body, string $messageId, array $attachments = [], ?string $footer = null): string { throw new RuntimeException('no e-mail in tests'); }
        },
    ]);
    $container = $builder->build();
    $kernel = $container->get(WorkshopApiKernel::class);
    $call = function (string $method, string $path, ?array $body, array $headers = [], string $lang = 'pl') use ($kernel): array {
        $server = ['HTTP_ACCEPT_LANGUAGE' => $lang, 'CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '10.0.0.1'];
        foreach ($headers as $k => $v) $server['HTTP_' . strtoupper(str_replace('-', '_', $k))] = $v;
        $request = Request::create('/api/v1/production' . $path, $method, [], [], [], $server, $body === null ? null : json_encode($body));
        $response = $kernel->handle($request, parse_url('/api/v1/production' . $path, PHP_URL_PATH));
        return [$response->getStatusCode(), json_decode((string) $response->getContent(), true)];
    };
    $manager = ['Authorization' => 'Bearer ' . $call('POST', '/auth/login', ['login' => 'manager', 'password' => 'Secret-123'])[1]['data']['access_token']];
    $codes = fn(array $b) => array_map(fn($e) => $e['field'] . ':' . $e['code'], $b['errors'] ?? []);

    // --- Tablet kierowcy : tryb, pojazd, parowanie
    [$s, $b] = $call('GET', '/kiosk/devices/vehicles', null, $manager);
    expectDrv($s === 200 && $b['data'][0]['label'] === 'DW 12345' && $b['data'][0]['driver'] === 'Jan Kowal', 'vehicles to choose for a driver tablet');
    [$s, $b] = $call('POST', '/kiosk/devices', ['name' => 'Tablet DW 12345', 'mode' => 'driver', 'vehicle_id' => 5, 'group_id' => 1], $manager);
    expectDrv($s === 201, 'driver tablet created');
    [, $pair] = $call('POST', '/kiosk/pair', ['code' => $b['data']['pairing_code']]);
    $driver = ['X-Device-Token' => $pair['data']['device_token']];
    expectDrv($pair['data']['device']['mode'] === 'driver' && $pair['data']['device']['group_id'] === null, 'paired in driver mode, no group');
    [, $b] = $call('GET', '/kiosk/device', null, $driver);
    expectDrv($b['data']['mode'] === 'driver' && $b['data']['vehicle_id'] === 5, 'device knows its mode and vehicle');
    [, $b] = $call('GET', '/kiosk/devices', null, $manager);
    expectDrv($b['data'][0]['mode'] === 'driver' && $b['data'][0]['vehicle_label'] === 'DW 12345', 'device list shows the vehicle');
    [$s, $b] = $call('POST', '/kiosk/devices', ['name' => 'X', 'mode' => 'driver', 'vehicle_id' => 999], $manager);
    expectDrv($s === 422 && $codes($b) === ['vehicle_id:REFERENCE_NOT_FOUND'], 'unknown vehicle refused');

    // --- Kierowca : lista (stanowisko Kierowca-dostawca, inaczej wszyscy) + PIN, jak na tablecie pracowni
    $pdo->exec("SET SESSION sql_mode = ''");
    $pdo->exec("INSERT INTO production_employee (id, name, surname, cost, id_section) VALUES (20, 'Jan', 'Kowal', 0, 1), (21, 'Ewa', 'Piekarz', 0, 1)");
    $pdo->exec("INSERT INTO n_prod_employee (id, id_production_employee, id_primary_group, active) VALUES (80, 20, NULL, 1), (81, 21, 1, 1)");
    $pdo->exec("SET SESSION sql_mode = @mode");
    [, $b] = $call('GET', '/kiosk/people', null, $driver);
    expectDrv(count($b['data']) === 2, 'no driver position yet: everybody listed');
    $pdo->exec("UPDATE n_prod_employee SET id_position = (SELECT id FROM n_position WHERE code = 'KIEROWCA') WHERE id = 80");
    [$s] = $call('PUT', '/kiosk/employees/80/credentials', ['pin' => '2468'], $manager);
    $call('PUT', '/kiosk/employees/81/credentials', ['pin' => '1357'], $manager);
    [, $b] = $call('GET', '/kiosk/people', null, $driver);
    // 27/10/2026 : tout le personnel, les chauffeurs (poste Kierowca) en tête et marqués.
    expectDrv($s === 200 && count($b['data']) === 2 && $b['data'][0]['name'] === 'Jan Kowal' && $b['data'][0]['has_pin'] === true
        && $b['data'][0]['driver'] === true && $b['data'][1]['driver'] === false, 'driver tablet lists the drivers (position) first with their PIN state, then everybody');
    [$s, $b] = $call('GET', '/driver/day', null, $driver);
    expectDrv($s === 401 && $b['description'] === 'EMPLOYEE_UNAUTHENTICATED', 'driver day needs the driver (list + PIN)');
    [$s, $b] = $call('POST', '/kiosk/identify', ['employee_id' => 80, 'pin' => '9999'], $driver);
    expectDrv($s === 401 && $b['description'] === 'PIN_INVALID', 'wrong PIN refused');
    [$s, $b] = $call('POST', '/kiosk/identify', ['employee_id' => 80, 'pin' => '2468'], $driver);
    expectDrv($s === 200 && $b['data']['employee']['name'] === 'Jan Kowal' && $b['data']['expires_in'] === 12 * 3600, 'driver identified for the whole tour (12 h)');
    $driver['X-Employee-Token'] = $b['data']['employee_token'];

    [, $b] = $call('POST', '/kiosk/devices', ['name' => 'Tablet Piekarnia', 'group_id' => 1], $manager);
    $atelier = ['X-Device-Token' => $call('POST', '/kiosk/pair', ['code' => $b['data']['pairing_code']])[1]['data']['device_token']];
    [, $b] = $call('POST', '/kiosk/identify', ['employee_id' => 81, 'pin' => '1357'], $atelier);
    expectDrv($b['data']['expires_in'] < 3600, 'workshop tablet keeps the short session');
    $atelier['X-Employee-Token'] = $b['data']['employee_token'];
    [$s, $b] = $call('GET', '/driver/day', null, $atelier, 'fr');
    expectDrv($s === 403 && $b['description'] === 'DEVICE_NOT_DRIVER' && str_contains($b['message'], 'tablette chauffeur'), 'workshop tablet cannot open the driver day');
    [$s, $b] = $call('GET', '/driver/day', null, ['X-Device-Token' => $driver['X-Device-Token'], 'X-Employee-Token' => $atelier['X-Employee-Token']]);
    expectDrv($s === 401, 'session of another tablet refused');

    // --- Trasa dnia
    [$s, $day] = $call('GET', '/driver/day', null, $driver);
    $day = $day['data'];
    expectDrv($s === 200 && $day['date'] === $today && $day['vehicle']['label'] === 'DW 12345' && count($day['stops']) === 1, 'day of the device vehicle');

    // --- Plan załadunku z biura (28/10/2026) : brak planu, wysłany, palety odhaczone, nieznane miejsce
    expectDrv($day['loading'] === null, 'no loading plan sent yet');
    [$s, $b] = $call('GET', '/driver/loading', null, $driver);
    expectDrv($s === 200 && $b['data']['vehicle_id'] === 5 && $b['data']['plan'] === null, 'loading plan: nothing sent yet');
    $container->get(App\Services\Logistics\LogisticsBoardService::class)->sendLoading(['date' => $today, 'vehicle_id' => 5], 1);
    [$s, $b] = $call('GET', '/driver/loading?date=' . $today . '&vehicle_id=5', null, $driver);
    $plan = $b['data']['plan'];
    expectDrv($s === 200 && $plan['version'] === 1 && $plan['total'] >= 1 && $plan['loaded'] === 0 && $plan['stops'][0]['name'] === 'Boulangerie Test'
        && $plan['stops'][0]['stop'] === 1 && $plan['slots'][0]['slot'] === 1, 'loading plan sent by the office: slots and stops');
    [$s, $b] = $call('POST', '/driver/loading/checks', ['date' => $today, 'vehicle_id' => 5, 'slot' => 1, 'loaded' => true], $driver);
    expectDrv($s === 200 && $b['data']['plan']['loaded'] === 1 && $b['data']['plan']['slots'][0]['loaded'] === true, 'pallet place checked as loaded');
    [$s, $b] = $call('POST', '/driver/loading/checks', ['date' => $today, 'vehicle_id' => 5, 'slot' => 99, 'loaded' => true], $driver, 'fr');
    expectDrv($s === 422 && $codes($b) === ['slot:DRIVER_LOAD_SLOT_UNKNOWN'] && str_contains($b['errors'][0]['message'], '99'), 'place outside the plan refused');
    [$s, $b] = $call('POST', '/driver/loading/checks', ['date' => $today, 'vehicle_id' => 5, 'slot' => 0], $driver);
    expectDrv($s === 422 && in_array('loaded:REQUIRED', $codes($b), true), 'checks validated');
    [, $b] = $call('GET', '/driver/day', null, $driver);
    expectDrv($b['data']['loading']['version'] === 1 && $b['data']['loading']['loaded'] === 1, 'route screen shows the loading progress');

    // --- Tablet pakowania (28/10/2026) : każdy sparowany tablet, bez PIN ; licznik zapisuje tablet
    [$s, $b] = $call('GET', '/kiosk/packing?date=' . $today, null, []);
    expectDrv($s === 401 && $b['description'] === 'DEVICE_UNAUTHENTICATED', 'packing tablet needs a paired device');
    $tablet = ['X-Device-Token' => $driver['X-Device-Token']];
    [$s, $b] = $call('GET', '/kiosk/packing?date=' . $today, null, $tablet);
    $item = $b['data']['items'][0] ?? null;
    expectDrv($s === 200 && $b['data']['date'] === $today && $item['product_id'] === 500 && $item['need'] === 50 && $item['pieces'] === 50 * 60
        && $item['clients'][0]['name'] === 'Boulangerie Test' && $b['data']['totals']['remaining'] === 50, 'packing day: 50 cartons of the croissant to pack, for whom');
    [$s, $b] = $call('PUT', '/kiosk/packing/500', ['date' => $today, 'packed' => 20], $tablet);
    expectDrv($s === 200 && $b['data']['items'][0]['packed'] === 20 && $b['data']['items'][0]['remaining'] === 30
        && (int) $pdo->query("SELECT updated_device FROM n_packing_count WHERE id_product = 500")->fetchColumn() > 0, 'packing counter saved by the tablet');
    [$s, $b] = $call('PUT', '/kiosk/packing/500', ['date' => $today, 'packed' => 10000], $tablet);
    expectDrv($s === 422 && $codes($b) === ['packed:OUT_OF_RANGE'], 'packing counter limited to 9999');
    [$s] = $call('PUT', '/kiosk/packing/99999', ['date' => $today, 'packed' => 1], $tablet);
    expectDrv($s === 404, 'unknown product refused');
    [$s] = $call('GET', '/kiosk/packing?date=20.10.2026', null, $tablet);
    expectDrv($s === 422, 'bad date refused');

    // --- Tablet pakowania, tryb « Paletyzacja » : klienci, kartony na paletę (operator), cofnięcie
    [$s, $b] = $call('GET', '/kiosk/pallets?date=' . $today, null, []);
    expectDrv($s === 401, 'pallets need a paired device');
    [$s, $b] = $call('GET', '/kiosk/pallets?date=' . $today . '&vehicle_id=5', null, $tablet);
    $line = $b['data']['clients'][0]['lines'][0] ?? null;
    expectDrv($s === 200 && $b['data']['vehicle_id'] === 5 && $b['data']['customer_id'] === 3 && $line['product_id'] === 500 && $line['ordered'] === 50 && $line['left'] === 50,
        'pallets: the client of the truck, 50 cartons to put on pallets');
    [$s, $b] = $call('POST', '/kiosk/pallets/entries', ['date' => $today, 'customer_id' => 3, 'product_id' => 500, 'cartons' => 12, 'employee_id' => 80, 'vehicle_id' => 5], $tablet);
    $line = $b['data']['clients'][0]['lines'][0];
    $entry = $b['data']['entries']['500'][0] ?? null;
    expectDrv($s === 201 && $line['on_pallet'] === 12 && $line['left'] === 38 && $entry['cartons'] === 12 && $entry['who'] === 'Jan Kowal'
        && (int) $pdo->query('SELECT id_device FROM n_pallet_entry WHERE id = ' . (int) $entry['id'])->fetchColumn() > 0, '12 cartons on the pallet by Jan, saved with the tablet');
    [$s, $b] = $call('POST', '/kiosk/pallets/entries', ['date' => $today, 'customer_id' => 3, 'product_id' => 999, 'cartons' => 1], $tablet, 'fr');
    expectDrv($s === 422 && $codes($b) === ['product_id:PALLET_PRODUCT_NOT_ORDERED'] && str_contains($b['errors'][0]['message'], 'commandé'), 'product not ordered by the client refused');
    [$s, $b] = $call('POST', '/kiosk/pallets/entries', ['date' => $today, 'customer_id' => 3, 'product_id' => 500, 'cartons' => 0], $tablet);
    expectDrv($s === 422 && $codes($b) === ['cartons:OUT_OF_RANGE'], 'cartons 1–999');
    [$s, $b] = $call('DELETE', '/kiosk/pallets/entries/' . (int) $entry['id'] . '?vehicle_id=5', null, $tablet);
    expectDrv($s === 200 && $b['data']['clients'][0]['lines'][0]['on_pallet'] === 0, 'last entry undone');
    [$s] = $call('DELETE', '/kiosk/pallets/entries/' . (int) $entry['id'], null, $tablet);
    expectDrv($s === 404, 'undo twice: not found');
    $stop = $day['stops'][0];
    expectDrv($stop['name'] === 'Boulangerie Test' && $stop['address'] === 'Rue Haute 12, 1000 Bruxelles, BE' && $stop['phone'] === '+32 2 000 00 00'
        && $stop['pallets'] === 2 && $stop['status'] === null, 'stop: address, phone, pallets (50 cartons / 48 per pallet)');
    expectDrv($stop['pallet_numbers'] === [4288, 4290] && $stop['pallets_estimated'] === false && $stop['instructions'] === [], 'stop: scanned pallet numbers, no instructions yet');

    // --- Instrukcje dostawy klienta : zaszyfrowane w bazie, odczytane na tablecie (alarm i klucz poufne)
    $info = $container->get(CustomerDeliveryInfoService::class);
    $info->save(3, ['delivery_procedure' => "Wejście od podwórza.\nPalety pod wiatą.", 'delivery_alarm' => 'Kod 4471#, wyłączyć w 30 s', 'delivery_key' => 'Skrytka 2580',
        'delivery_freezer' => 'Zamrażarka nr 2 na zapleczu', 'delivery_contact' => ''], 'Tester');
    $raw = (string) $pdo->query('SELECT payload FROM n_customer_delivery_info WHERE id_customer = 3')->fetchColumn();
    expectDrv(str_starts_with($raw, 'd1:') && !str_contains($raw, '4471') && !str_contains($raw, 'Skrytka'), 'delivery instructions encrypted at rest');
    $got = $info->get(3);
    expectDrv($got['fields']['alarm'] === 'Kod 4471#, wyłączyć w 30 s' && $got['fields']['contact'] === '' && $got['updated_by'] === 'Tester' && !$got['unreadable'], 'instructions read back');
    try { $info->save(3, ['delivery_procedure' => str_repeat('x', 2001)], null); throw new RuntimeException('FAILED: long text accepted'); }
    catch (CustomException $e) { expectDrv($e->getCode() === 422, 'instruction length limited'); }
    [, $day] = $call('GET', '/driver/day', null, $driver, 'fr');
    $ins = array_column($day['data']['stops'][0]['instructions'], null, 'key');
    expectDrv(array_keys($ins) === ['procedure', 'alarm', 'key', 'freezer'] && $ins['alarm']['secret'] === true && $ins['procedure']['secret'] === false
        && $ins['alarm']['label'] === 'Alarme (code, désactiver et réactiver)' && $ins['key']['value'] === 'Skrytka 2580', 'tablet gets decrypted instructions, secrets flagged');
    $pdo->exec("INSERT INTO n_customer_delivery_info (id_customer, payload) VALUES (4, 'd1:zepsute:dane:x')");
    expectDrv($info->get(4)['unreadable'] === true && $info->forCustomers([4]) === [], 'unreadable instructions (other server secret) are not shown');
    $info->save(4, ['delivery_procedure' => ' ', 'delivery_alarm' => ''], null);
    expectDrv((int) $pdo->query('SELECT COUNT(*) FROM n_customer_delivery_info WHERE id_customer = 4')->fetchColumn() === 0, 'empty instructions removed');

    // --- Przyjazd : zdjęcie przed rozładunkiem (postój « na miejscu »), powtórka z kolejki bez kopii, limit zdjęć
    $jpegPhoto = function (): string { $im = imagecreatetruecolor(400, 300); imagefill($im, 0, 0, imagecolorallocate($im, 90, 140, 200)); ob_start(); imagejpeg($im, null, 70); return 'data:image/jpeg;base64,' . base64_encode((string) ob_get_clean()); };
    $arrivedAt = date('Y-m-d H:i:s', time() - 900);
    $before = ['date' => $today, 'customer_id' => 3, 'vehicle_id' => 5, 'kind' => 'before', 'photo' => $jpegPhoto(), 'taken_at' => $arrivedAt, 'client_uuid' => 'p-1', 'driver_name' => 'Jan Kowal'];
    [$s, $b] = $call('POST', '/driver/photos', $before, $driver);
    expectDrv($s === 201 && $b['data']['kind'] === 'before' && $b['data']['count'] === 1 && $b['data']['taken_at'] === $arrivedAt, 'photo before unloading recorded');
    $photoId = $b['data']['id'];
    [$s, $b] = $call('POST', '/driver/photos', $before, $driver);
    expectDrv($s === 201 && $b['data']['id'] === $photoId && $b['data']['count'] === 1, 'replayed photo (offline queue) not duplicated');
    $stopRow = $pdo->query('SELECT * FROM n_delivery_stop WHERE id_customer = 3')->fetch();
    expectDrv($stopRow['status'] === 'arrived' && $stopRow['arrived_at'] === $arrivedAt, 'arrival recorded with the photo time');
    [$s, $b] = $call('POST', '/driver/photos', ['date' => $today, 'customer_id' => 3, 'kind' => 'before'], $driver);
    expectDrv($s === 422 && $codes($b) === ['photo:REQUIRED'], 'photo required');
    [$s, $b] = $call('POST', '/driver/photos', ['date' => $today, 'customer_id' => 4, 'kind' => 'before', 'photo' => $jpegPhoto()], $driver);
    expectDrv($s === 422 && $codes($b) === ['customer_id:DRIVER_CUSTOMER_NOT_PLANNED'], 'photo for a customer without delivery refused');
    $params = $container->get(App\Repositories\Workshop\ParamRepository::class);
    $params->setValue('driver.max_photos', '2', null);
    [$s] = $call('POST', '/driver/photos', ['client_uuid' => 'p-2', 'taken_at' => date('Y-m-d H:i:s', time() - 800)] + $before, $driver);
    [$s3, $b] = $call('POST', '/driver/photos', ['client_uuid' => 'p-3'] + $before, $driver, 'fr');
    expectDrv($s === 201 && $s3 === 422 && $codes($b) === ['photo:DRIVER_PHOTO_LIMIT'] && str_contains($b['errors'][0]['message'], '2 photos'), 'photo limit per kind');
    $params->setValue('driver.max_photos', '6', null);
    [, $day] = $call('GET', '/driver/day', null, $driver);
    $stop = $day['data']['stops'][0];
    expectDrv($stop['status'] === 'arrived' && $stop['arrived_at'] === $arrivedAt && count($stop['photos']['before']) === 2 && $stop['photos']['after'] === []
        && $day['data']['counts']['arrived'] === 1 && $day['data']['counts']['delivered'] === 0 && $day['data']['max_photos'] === 6, 'day shows the arrival and photos');

    // [311] Start trasy : podpis kierowcy obowiązkowy (pole 23 CMR, przewoźnik).
    $sigPng = function (): string { $im = imagecreatetruecolor(600, 200); imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
        imageline($im, 20, 150, 580, 40, imagecolorallocate($im, 0, 0, 0)); ob_start(); imagepng($im); return 'data:image/png;base64,' . base64_encode((string) ob_get_clean()); };
    [$s, $b] = $call('POST', '/driver/run', ['date' => $today, 'vehicle_id' => 5, 'action' => 'start'], $driver);
    expectDrv($s === 422 && $codes($b) === ['signature:REQUIRED'], 'first start of the day needs the driver signature (CMR box 23)');
    [$s, $b] = $call('POST', '/driver/run', ['date' => $today, 'vehicle_id' => 5, 'action' => 'start', 'driver_name' => 'Ktoś inny', 'signature' => $sigPng()], $driver);
    expectDrv($s === 200 && $b['data']['started_at'] !== null && $b['data']['finished_at'] === null && $b['data']['driver_name'] === 'Jan Kowal' && $b['data']['cmr_signed_at'] !== null,
        'run started with the driver signature, driver = person identified with the PIN (typed name ignored)');
    [$s, $b] = $call('POST', '/driver/run', ['date' => $today, 'vehicle_id' => 5, 'action' => 'sign'], $driver);
    expectDrv($s === 422 && $codes($b) === ['signature:REQUIRED'], 're-sign needs a signature');
    [$s] = $call('POST', '/driver/run', ['date' => $today, 'vehicle_id' => 5, 'action' => 'start'], $driver);
    expectDrv($s === 200, 'start again (already signed) needs no new signature');
    // Pola 22 i 23 CMR : wystawca wysyłki z ERP (zapisany podpis) i kierowca trasy.
    $pdo->exec("SET @mode := @@SESSION.sql_mode");
    $pdo->exec("SET SESSION sql_mode = ''");
    $pdo->exec("INSERT INTO document_cmr (id, id_document_wz, id_customer, id_carrier, id_carrier_vehicle) VALUES (901, 1, 3, 1, 5)");
    $pdo->exec("SET SESSION sql_mode = @mode");
    $pdo->exec("INSERT INTO shipment_log (id, shipment_date, id_customer, id_wz, id_cmr, id_wdt, id_diff, id_employee) VALUES (951, '{$today}', 3, 1, 901, 1, 1, 1)");
    $sigRepo = $container->get(App\Repositories\Document\CmrSignatureRepository::class);
    expectDrv($sigRepo->sender(901) === null, 'no issuer recorded → box 22 stays empty');
    $sigRepo->setIssuer(951, 1);
    expectDrv($sigRepo->sender(901) === null, 'issuer without a saved signature → box 22 stays empty');
    $sigRepo->saveUserSignature(1, base64_decode(substr($sigPng(), 22)));
    $sender = $sigRepo->sender(901);
    $carrier = $sigRepo->carrier(901);
    expectDrv($sender && $sender['name'] === 'Anna K.' && str_starts_with($sender['signature'], "\x89PNG"), 'box 22 : issuer name and saved signature');
    expectDrv($carrier && $carrier['name'] === 'Jan Kowal' && str_starts_with($carrier['signature'], "\x89PNG"), 'box 23 : driver signature of the tour');
    $pdo->exec('DELETE FROM shipment_log WHERE id = 951');
    $pdo->exec('DELETE FROM document_cmr WHERE id = 901');

    // --- Dostawa : podpis obowiązkowy, potem zapis z podpisem i zdjęciem
    $png = function (int $w, int $h): string { $im = imagecreatetruecolor($w, $h); imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
        imageline($im, 10, 10, $w - 10, $h - 10, imagecolorallocate($im, 0, 0, 0)); ob_start(); imagepng($im); return 'data:image/png;base64,' . base64_encode((string) ob_get_clean()); };
    $jpeg = function (): string { $im = imagecreatetruecolor(320, 240); imagefill($im, 0, 0, imagecolorallocate($im, 200, 120, 60)); ob_start(); imagejpeg($im, null, 70); return 'data:image/jpeg;base64,' . base64_encode((string) ob_get_clean()); };
    [$s, $b] = $call('POST', '/driver/stops', ['date' => $today, 'customer_id' => 3, 'status' => 'delivered', 'receiver_name' => 'Marie'], $driver);
    expectDrv($s === 422 && $codes($b) === ['signature:REQUIRED'], 'signature required for a delivery');
    $delivery = ['date' => $today, 'customer_id' => 3, 'vehicle_id' => 5, 'status' => 'delivered', 'receiver_name' => 'Marie Dupont', 'pallets_delivered' => 2,
        'pallets_returned' => 1, 'signature' => $png(600, 200), 'photo' => $jpeg(), 'lat' => 50.8466, 'lng' => 4.3528, 'recorded_at' => date('Y-m-d H:i:s'), 'driver_name' => 'Jan Kowal',
        'client_uuid' => 'u-1'];
    // [310] Palety : każda zeskanowana (QR + zdjęcie) albo uzasadnienie ; paleta innego klienta / nieznana odrzucona
    [$s, $b] = $call('POST', '/driver/stops', $delivery, $driver);
    expectDrv($s === 422 && $codes($b) === ['pallets_note:DRIVER_PALLETS_NOT_SCANNED'] && str_contains($b['errors'][0]['message'], '4288, 4290'), 'delivery needs every pallet scanned');
    $scan = ['date' => $today, 'customer_id' => 3, 'vehicle_id' => 5, 'pallet_no' => 4290, 'method' => 'qr', 'photo' => $jpegPhoto(), 'client_uuid' => 'pal-1', 'driver_name' => 'Jan Kowal'];
    [$s, $b] = $call('POST', '/driver/pallets', ['photo' => null] + $scan, $driver);
    expectDrv($s === 422 && $codes($b) === ['photo:REQUIRED'], 'pallet photo required');
    [$s, $b] = $call('POST', '/driver/pallets', ['pallet_no' => 5001] + $scan, $driver, 'fr');
    expectDrv($s === 422 && $codes($b) === ['pallet_no:DRIVER_PALLET_OTHER_CUSTOMER'] && str_contains($b['errors'][0]['message'], 'Bez dostawy'), 'pallet of another customer refused');
    [$s, $b] = $call('POST', '/driver/pallets', ['pallet_no' => 9999] + $scan, $driver);
    expectDrv($s === 422 && $codes($b) === ['pallet_no:DRIVER_PALLET_UNKNOWN'], 'unknown pallet refused');
    [$s, $b] = $call('POST', '/driver/pallets', $scan, $driver);
    expectDrv($s === 201 && $b['data']['scanned'] === 1 && $b['data']['total'] === 2 && $b['data']['pallet_no'] === 4290, 'pallet scanned with photo');
    [$s, $b] = $call('POST', '/driver/pallets', $scan, $driver);
    expectDrv($s === 201 && $b['data']['scanned'] === 1 && (int) $pdo->query("SELECT COUNT(*) FROM n_delivery_media WHERE kind = 'photo_pallet'")->fetchColumn() === 1, 'replayed scan (offline queue) not duplicated');
    [$s, $b] = $call('POST', '/driver/stops', ['receipt_mode' => 'absent', 'signature' => null] + $delivery, $driver);
    expectDrv($s === 422 && $codes($b) === ['pallets_note:DRIVER_PALLETS_NOT_SCANNED'] && str_contains($b['errors'][0]['message'], '4288') && !str_contains($b['errors'][0]['message'], '4290'), 'still one pallet to scan');
    [$s, $b] = $call('POST', '/driver/pallets', ['pallet_no' => 4288, 'method' => 'manual', 'client_uuid' => 'pal-2'] + $scan, $driver);
    expectDrv($s === 201 && $b['data']['scanned'] === 2 && $b['data']['total'] === 2, 'second pallet typed by hand');
    // Tryby odbioru : klient nieobecny (zdjęcie po dostawie obowiązkowe), CMR (musi istnieć z fakturowania)
    [$s, $b] = $call('POST', '/driver/stops', ['receipt_mode' => 'absent', 'signature' => null, 'receiver_name' => null] + $delivery, $driver);
    expectDrv($s === 422 && $codes($b) === ['photo:DRIVER_ABSENT_PHOTO_REQUIRED'], 'absent customer: photo after delivery required');
    [$s, $b] = $call('POST', '/driver/stops', ['receipt_mode' => 'cmr'] + $delivery, $driver);
    expectDrv($s === 422 && $codes($b) === ['receipt_mode:DRIVER_CMR_MISSING'], 'CMR mode needs the CMR from invoicing');
    [$s, $b] = $call('POST', '/driver/stops', $delivery, $driver);
    expectDrv($s === 201 && $b['data']['status'] === 'delivered', 'delivery recorded');
    [$s] = $call('POST', '/driver/stops', $delivery, $driver);
    expectDrv($s === 201 && (int) $pdo->query('SELECT COUNT(*) FROM n_delivery_stop')->fetchColumn() === 1
        && (int) $pdo->query("SELECT COUNT(*) FROM n_delivery_media WHERE kind IN ('signature', 'photo')")->fetchColumn() === 2, 'replayed record (offline queue) updates the same stop');
    expectDrv($pdo->query('SELECT arrived_at FROM n_delivery_stop')->fetchColumn() === $arrivedAt, 'delivery keeps the arrival time');
    [$s, $b] = $call('POST', '/driver/photos', ['date' => $today, 'customer_id' => 3, 'kind' => 'after', 'photo' => $jpegPhoto(), 'client_uuid' => 'p-after'], $driver);
    expectDrv($s === 201 && $b['data']['count'] === 1 && $pdo->query('SELECT status FROM n_delivery_stop')->fetchColumn() === 'delivered', 'photo after unloading keeps the delivered status');
    [, $day] = $call('GET', '/driver/day', null, $driver);
    $stop = $day['data']['stops'][0];
    expectDrv($stop['status'] === 'delivered' && $stop['receiver_name'] === 'Marie Dupont' && $stop['has_signature'] && $stop['has_photo']
        && $day['data']['counts']['delivered'] === 1, 'day shows the delivery');
    [$s, $b] = $call('POST', '/driver/stops', ['date' => $today, 'customer_id' => 4, 'status' => 'problem', 'reason' => 'closed'], $driver);
    expectDrv($s === 422 && $codes($b) === ['customer_id:DRIVER_CUSTOMER_NOT_PLANNED'], 'customer without delivery that day refused');
    [$s, $b] = $call('POST', '/driver/stops', ['date' => date('Y-m-d', strtotime('-30 days')), 'customer_id' => 3, 'status' => 'problem', 'reason' => 'closed'], $driver);
    expectDrv($s === 422 && $codes($b) === ['date:DRIVER_DATE_OUT_OF_RANGE'], 'old shipping day refused');
    [$s, $b] = $call('POST', '/driver/stops', ['date' => $today, 'customer_id' => 3, 'status' => 'delivered', 'receiver_name' => 'X', 'signature' => 'data:image/png;base64,AAAA'], $driver);
    expectDrv($s === 422 && $codes($b) === ['signature:INVALID_IMAGE'], 'broken image refused');

    // --- ERP : dostawy dnia, PDF potwierdzenia, status u klienta
    $service = $container->get(DriverService::class);
    $erp = $service->erpDay($today);
    $row = $erp['trucks'][0]['rows'][0];
    expectDrv($erp['trucks'][0]['label'] === 'DW 12345' && $erp['trucks'][0]['driver'] === 'Jan Kowal' && $row['stop']['status'] === 'delivered'
        && $row['stop']['pallets_returned'] === 1 && $row['stop']['signature_id'] !== null && count($row['stop']['photo_ids']) === 1 && $erp['totals']['delivered'] === 1, 'ERP delivery list');
    expectDrv(str_ends_with($erp['trucks'][0]['tour_url'], '/driver?date=' . $today . '&vehicle=5') && str_starts_with($erp['trucks'][0]['tour_qr'], '<svg')
        && str_contains($erp['trucks'][0]['tour_qr'], '<path d="M'), 'ERP: QR code of the tour (vehicle + day) for the driver tablet');
    $pdf = $service->proofPdf($row['stop']['id'], 'fr');
    expectDrv(str_starts_with($pdf['content'], '%PDF') && str_starts_with($pdf['filename'], 'POTWIERDZENIE_DOSTAWY_Boulangerie_Test_') && strlen($pdf['content']) > 20000, 'proof of delivery PDF with signature and photo');
    expectDrv($service->statuses($today)[3]['status'] === 'delivered', 'status for the day loading page');
    expectDrv($service->media($row['stop']['signature_id'])['mime'] === 'image/png', 'signature image served');
    expectDrv(count($row['stop']['before_ids']) === 2 && count($row['stop']['after_ids']) === 1 && $row['pallet_numbers'] === [4288, 4290] && $row['stop']['arrived_at'] === $arrivedAt, 'ERP list: photos before / after, pallet numbers, arrival');
    $tour = $service->tourPdf($today, 5, null, 'pl');
    expectDrv(str_starts_with($tour['content'], '%PDF') && $tour['filename'] === 'RAPORT_TRASY_DW_12345_' . $today . '.pdf' && strlen($tour['content']) > strlen($pdf['content']), 'tour report PDF with photos');
    if (getenv('DRIVER_PDF_OUT')) file_put_contents((string) getenv('DRIVER_PDF_OUT'), $tour['content']);
    $one = $service->tourPdf($today, 5, 3, 'fr');
    expectDrv(str_starts_with($one['content'], '%PDF') && str_starts_with($one['filename'], 'POTWIERDZENIE_DOSTAWY_Boulangerie_Test_'), 'report of one customer');
    try { $service->tourPdf($today, 5, 4, 'pl'); throw new RuntimeException('FAILED: report of a customer outside the tour'); }
    catch (CustomException $e) { expectDrv($e->getCode() === 404, 'customer outside the tour → 404'); }
    [$s, $b] = $call('GET', '/driver/report?date=' . $today, null, $driver);
    expectDrv($s === 200 && str_starts_with($b['data']['filename'], 'RAPORT_TRASY_') && str_starts_with(base64_decode($b['data']['content_base64']), '%PDF'), 'driver downloads the tour report');
    [$s] = $call('GET', '/driver/report', null, $driver);
    expectDrv($s === 422, 'report needs the date');
    // Raport miesięczny : postój « na miejscu » nie liczy się jako dostawa.
    $pdo->exec("INSERT INTO n_delivery_stop (ship_date, id_customer, status, recorded_at) VALUES ('{$today}', 4, 'arrived', NOW())");
    $summary = $container->get(App\Repositories\Logistics\DeliveryRepository::class)->summary($today, $today);
    expectDrv(array_sum(array_column($summary, 'n')) === 1 && $summary[0]['status'] === 'delivered', 'monthly summary ignores arrivals');
    $pdo->exec("DELETE FROM n_delivery_stop WHERE id_customer = 4");

    // --- Problem : powiadomienie w dzwonku, status zastąpiony ; koniec trasy ; dokumenty dnia
    [$s] = $call('POST', '/driver/stops', ['date' => $today, 'customer_id' => 3, 'status' => 'problem', 'reason' => 'damaged', 'note' => '2 kartony zgniecione'], $driver);
    $note = $pdo->query("SELECT * FROM app_notification WHERE type = 'delivery_problem'")->fetch();
    expectDrv($s === 201 && $note && str_contains($note['body'], 'Boulangerie Test : Uszkodzenie — 2 kartony zgniecione') && str_contains($note['link_url'], '/logistics/deliveries?date=' . $today), 'problem → notification in the ERP bell');
    expectDrv($service->statuses($today)[3]['reason_label'] === 'Uszkodzenie', 'stop now a problem');
    [$s, $b] = $call('POST', '/driver/run', ['date' => $today, 'vehicle_id' => 5, 'action' => 'finish'], $driver);
    expectDrv($s === 200 && $b['data']['finished_at'] !== null && $b['data']['driver_name'] === 'Jan Kowal', 'run finished, driver kept');
    // [310] Temperatura zamrażarki (zdjęcie nieobowiązkowe), « Coś nie tak » (zdjęcie + opis, nie blokuje), dokumenty punktu
    [$s, $b] = $call('POST', '/driver/photos', ['date' => $today, 'customer_id' => 3, 'kind' => 'temperature', 'photo' => $jpegPhoto(), 'client_uuid' => 't-1'], $driver);
    expectDrv($s === 201 && $b['data']['kind'] === 'temperature', 'freezer temperature photo');
    [$s, $b] = $call('POST', '/driver/incidents', ['date' => $today, 'customer_id' => 3, 'kind' => 'pallet_damaged', 'note' => 'folia rozdarta'], $driver);
    expectDrv($s === 422 && $codes($b) === ['photo:REQUIRED'], 'incident needs a photo');
    [$s, $b] = $call('POST', '/driver/incidents', ['date' => $today, 'customer_id' => 3, 'kind' => 'pallet_damaged', 'note' => 'folia rozdarta', 'photo' => $jpegPhoto(), 'client_uuid' => 'i-1'], $driver);
    $inc = $pdo->query("SELECT body FROM app_notification WHERE type = 'delivery_problem' AND title = 'Zgłoszenie kierowcy'")->fetchColumn();
    expectDrv($s === 201 && $b['data']['kind'] === 'pallet_damaged' && $inc && str_contains($inc, 'folia rozdarta'), 'incident recorded and in the ERP bell');
    [, $day] = $call('GET', '/driver/day', null, $driver);
    $stop = $day['data']['stops'][0];
    expectDrv(count($stop['pallet_scans']) === 2 && count($stop['incidents']) === 1 && count($stop['photos']['temperature']) === 1 && $day['data']['incident_kinds'], 'day shows scans, incidents, temperature');
    [$s] = $call('GET', '/driver/stop-document?date=' . $today . '&customer_id=3&type=wz', null, $driver);
    expectDrv($s === 404, 'no WZ yet for the stop');
    [$s, $b] = $call('GET', '/driver/stop-document?date=' . $today . '&customer_id=3&type=xx', null, $driver);
    expectDrv($s === 422, 'unknown document type');
    $labels = $container->get(App\Services\Logistics\PalletLabelService::class)->pdf($today, 3);
    expectDrv(str_starts_with($labels['file_string'], '%PDF') && $labels['filename'] === 'ETYKIETY_PALET_' . $today . '_3.pdf' && substr_count($labels['file_string'], '/Type /Page') >= 2, 'pallet labels with QR (one page per pallet)');
    // Jour sans palette, date invalide : message clair (CustomException de l'application), jamais une classe introuvable.
    foreach ([['2031-01-06', 404], ['2031-13-40', 422]] as [$labelDate, $labelCode]) {
        try { $container->get(App\Services\Logistics\PalletLabelService::class)->pdf($labelDate, 3); $labelError = null; } catch (Throwable $labelError) {}
        expectDrv($labelError instanceof App\Exceptions\CustomException && $labelError->getCode() === $labelCode, "pallet labels {$labelDate}: clear error {$labelCode} (" . ($labelError ? get_class($labelError) . ' ' . $labelError->getMessage() : 'none') . ')');
    }
    if (getenv('DRIVER_LABEL_OUT')) file_put_contents((string) getenv('DRIVER_LABEL_OUT'), $labels['file_string']);
    [$s, $b] = $call('GET', '/driver/documents?date=' . $today, null, $driver);
    expectDrv($s === 200 && $b['data']['filename'] === 'DOKUMENTY_DLA_KIEROWCOW_' . $today . '.pdf' && str_starts_with(base64_decode($b['data']['content_base64']), '%PDF'), 'documents of the day for the driver');
} finally {
    $pdo->exec("DROP DATABASE IF EXISTS {$testDb}");
}

echo "driver_tablet_test: OK\n";
