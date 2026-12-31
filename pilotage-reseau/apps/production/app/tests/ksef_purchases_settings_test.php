<?php
declare(strict_types=1);
/*
 * KSeF : factures d'achat et réglages, contre un faux KSeF en mémoire (tests/support/fake_ksef.php, aucun appel réel).
 * « Pobierz nowe z KSeF » ne perd aucune facture (plus de 50, limite 429, facture enregistrée en retard, XML illisible) ;
 * recherche par période complète ; pages de l'aperçu ; date de fin du token, avertissement 30 jours avant ; « Sprawdź
 * połączenie » se connecte vraiment ; adresses /ajax KSeF fermées à qui n'a pas la page (403).
 *   php tests/ksef_purchases_settings_test.php
 * Structures recopiées depuis TFB_TEST_SOURCE_DB (défaut erp) ; la base fx_ksef_purchases_test est recréée puis supprimée.
 */
require_once __DIR__ . '/../public/vendor/autoload.php';
require_once __DIR__ . '/../App/Core/functions.php';
require_once __DIR__ . '/support/fake_ksef.php';

use App\Controllers\Web\Settings\KsefPurchaseInvoiceController;
use App\Controllers\Web\Settings\KsefSettingsController;
use App\Controllers\Web\Shipping\KsefSubmissionController;
use App\Core\Api\Workshop\ApiContext;
use App\Core\Api\Workshop\Translator;
use App\Services\Ksef\KsefApiClient;
use App\Services\Ksef\KsefIntegrationSettingsService;
use App\Services\Ksef\KsefPurchaseInvoiceService;
use App\Services\Workshop\Migration\MigrationRunner;
use App\Services\Workshop\Supply\InvoiceService;
use App\Services\Workshop\Supply\KsefInvoiceSource;
use App\Services\Workshop\Supply\KsefPurchaseSource;

$n = 0;
function check(bool $ok, string $label): void
{
    global $n;
    $n++;
    if (!$ok) throw new RuntimeException('FAILED: ' . $label);
    echo "ok {$n} {$label}\n";
}

$source = getenv('TFB_TEST_SOURCE_DB') ?: 'erp';
$testDb = 'fx_ksef_purchases_test';
try {
    $pdo = new PDO((getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock') . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) {
    echo "ksef_purchases_settings_test: SKIPPED (no database: {$e->getMessage()})\n";
    exit(0);
}
$pdo->exec("DROP DATABASE IF EXISTS {$testDb}");
$pdo->exec("CREATE DATABASE {$testDb} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
try {
    foreach (['user', 'production_sections', 'production_employee', 'final_product', 'product_recipe', 'product_recipe_connection', 'raw_material', 'unit',
                 'customer_order', 'customer_order_product', 'carton_stock', 'document_wdt', 'document_wdt_product', 'communication_template', 'recipe_competency', 'customer',
                 'document_order_shipping_difference', 'carrier', 'carrier_vehicle', 'category_product', 'flattened_recipe_ingredient', 'category_material', 'erp_company_other_settings',
                 'supplier', 'raw_material_price_changelog', 'cost_month', 'cost_month_employee', 'cost_month_fixed_cost', 'cost_month_logistics', 'cost_media_month',
                 'cost_media_section_allocation', 'cost_media_type', 'cost_logistics_type', 'communication_message', 'communication_message_attachment', 'communication_email_account',
                 'erp_company_data', 'flattened_recipe_recipe', 'product_preparation_type', 'product_recipe_preparation_connection', 'product_recipe_type', 'product_recipe_preparation_step',
                 'product_recipe_prepare_instruction_connection', 'test_product', 'test_product_status', 'test_product_type', 'test_product_stage', 'test_product_changelog', 'shipment_log', 'ksef_submission', 'ksef_integration_settings', 'ksef_event_log'] as $table) {
        $pdo->exec("CREATE TABLE {$testDb}.{$table} LIKE {$source}.{$table}");
    }
    $pdo->exec("USE {$testDb}");
    $pdo->exec("INSERT INTO user (id, name, surname, displayed_name, email, phone, permission, login, password) VALUES
        (1, 'Ola', 'F', 'Ola F.', 'o@example.invalid', '1', 0, 'ola', 'x'), (2, 'Jan', 'P', 'Jan P.', 'j@example.invalid', '1', 0, 'jan', 'x')");
    $pdo->exec("INSERT INTO production_sections (id, name, depreciation, water_cost, power_supply_cost, fuel_cost, other_cost) VALUES (1, 'Piekarnia', 0, 0, 0, 0, 0)");
    (new MigrationRunner($pdo, __DIR__ . '/../migrations/tfb'))->apply();
    $pdo->exec("SET SESSION sql_mode = ''");
    $pdo->exec("INSERT INTO erp_company_data (id, wdt_company_nip) VALUES (1, '1234567890')");
    $pdo->exec("INSERT INTO n_user_position (id_user, id_position) SELECT 1, id FROM n_position WHERE code = 'ADMINISTRACJA'");
    $pdo->exec("INSERT INTO n_user_position (id_user, id_position) SELECT 2, id FROM n_position WHERE code = 'PIEKARZ'");

    $fake = new FakeKsef();
    $builder = new DI\ContainerBuilder();
    $builder->addDefinitions([PDO::class => $pdo, KsefApiClient::class => $fake, KsefInvoiceSource::class => DI\get(KsefPurchaseSource::class),
        App\Services\Finances\Fx\NbpHttpClient::class => new class implements App\Services\Finances\Fx\NbpHttpClient {
            public function get(string $url): array { throw new RuntimeException('no NBP call in tests'); }
        },
        App\Services\Communication\SmtpTransport::class => new class implements App\Services\Communication\SmtpTransport {
            public function send(array $account, string $to, string $subject, string $body, string $messageId, array $attachments = [], ?string $footer = null): string { throw new RuntimeException('no e-mail in tests'); }
        }]);
    $c = $builder->build();

    // --- Droits (ksef-09) : mêmes droits que les pages ---
    $body = static fn($r): array => json_decode((string) $r->getContent(), true) ?? [];
    $all = [
        'settings' => fn() => $c->get(KsefSettingsController::class)->ajaxSave(), 'check' => fn() => $c->get(KsefSettingsController::class)->ajaxCheck(),
        'purchases' => fn() => $c->get(KsefPurchaseInvoiceController::class)->ajaxList(), 'purchase XML' => fn() => $c->get(KsefPurchaseInvoiceController::class)->xml('5260250274-20261020-0A1B2C3D4E5F-01'),
        'send' => fn() => $c->get(KsefSubmissionController::class)->send(1), 'refresh' => fn() => $c->get(KsefSubmissionController::class)->refreshStatuses(), 'UPO' => fn() => $c->get(KsefSubmissionController::class)->upo(1),
    ];
    foreach (['nobody' => null, 'a baker' => 2] as $who => $user) {
        $_SESSION['USER'] = $user === null ? null : ['id' => $user];
        $codes = array_map(static fn($f) => $f()->getStatusCode(), $all);
        check(array_unique(array_values($codes)) === [403], "KSeF addresses answer 403 to {$who}");
    }
    check($fake->calls === [] && $pdo->query('SELECT COUNT(*) FROM ksef_integration_settings')->fetchColumn() == 0, 'nothing read, nothing written, KSeF not called');
    $_SESSION['USER'] = ['id' => 1];
    $codes = array_map(static fn($f) => $f()->getStatusCode(), $all);
    check(!in_array(403, $codes, true), 'the office keeps its access');

    // --- Réglages : token, date de fin, connexion (ksef-15) ---
    $settings = $c->get(KsefIntegrationSettingsService::class);
    $day = static fn(int $d): string => date('Y-m-d', strtotime(($d >= 0 ? '+' : '') . $d . ' days'));
    $s = $settings->save(['environment' => 'production', 'token' => 'fake-token']);
    check($s['settings']['tokenConfigured'] && $s['settings']['tokenDateMissing'] && str_contains($s['message'], 'datę ważności'), 'token saved without its expiry date : the screen asks for it');
    $s = $settings->save(['environment' => 'production', 'tokenExpiresAt' => $day(45)]);
    check($s['settings']['tokenWarning'] === null && !$s['settings']['tokenDateMissing'] && $s['settings']['tokenConfigured'], 'expiry in 45 days : no warning, token kept');
    check(str_contains((string) $settings->getPublicSettings($day(15))['tokenWarning'], 'za 30 dni') && str_contains((string) $settings->getPublicSettings($day(46))['tokenWarning'], 'stracił ważność'), 'warning 30 days before, and after the end');
    $s = $settings->save(['environment' => 'production', 'token' => 'fake-token']);
    check($s['settings']['tokenExpiresAt'] === null, 'a new token does not keep the date of the old one');
    try { $settings->save(['environment' => 'production', 'tokenExpiresAt' => '2027-02-31']); $bad = false; } catch (InvalidArgumentException) { $bad = true; }
    check($bad, 'impossible date refused');
    $fake->calls = [];
    $r = $settings->checkConnection();
    check(str_contains($r['message'], 'token jest ważny') && in_array('POST production /auth/token/redeem', $fake->calls, true), 'the test really logs in');
    $fake->loginCode = 450;
    $r = $c->get(KsefSettingsController::class)->ajaxCheck();
    check($r->getStatusCode() === 422 && $body($r)['ok'] === false && str_contains($body($r)['message'], 'Nieprawidłowy token') && str_contains($body($r)['settings']['lastConnectionCheckMessage'], 'Błąd'), 'refused token : error shown and kept as last result');
    $fake->loginCode = 200;

    // --- Factures d'achat ---
    $_SESSION = ['USER' => ['id' => 1]];
    $svc = $c->get(InvoiceService::class);
    $ctx = new ApiContext('k1', new Translator('pl'), 1, [], ['prod.supply.write' => true, 'prod.supply.read' => true]);
    /** Facture d'achat : enregistrée il y a $minutes minutes, émise il y a $issued jours. */
    $add = function (int $i, int $minutes, int $issued, ?string $xml = null) use ($fake): string {
        $number = sprintf('5260250274-20261020-%012X-01', $i);
        $date = date('Y-m-d', strtotime("-{$issued} days"));
        $fake->purchases[] = ['ksefNumber' => $number, 'invoiceNumber' => 'F/' . $i, 'issueDate' => $date, 'invoicingDate' => gmdate(DATE_ATOM, time() - 60 * $minutes), 'permanentStorageDate' => gmdate(DATE_ATOM, time() - 60 * $minutes),
            'seller' => ['nip' => '5260250274', 'name' => 'Młyn test'], 'netAmount' => 10.0, 'grossAmount' => 12.3, 'currency' => 'PLN'];
        $fake->xml[$number] = $xml ?? '<?xml version="1.0" encoding="UTF-8"?><Faktura xmlns="http://crd.gov.pl/wzor/2025/06/25/13775/"><Podmiot1><DaneIdentyfikacyjne><NIP>5260250274</NIP><Nazwa>Młyn test</Nazwa></DaneIdentyfikacyjne></Podmiot1>'
            . '<Podmiot2><DaneIdentyfikacyjne><NIP>1234567890</NIP><Nazwa>ATELIER</Nazwa></DaneIdentyfikacyjne></Podmiot2>'
            . "<Fa><KodWaluty>PLN</KodWaluty><P_1>{$date}</P_1><P_2>F/{$i}</P_2><P_13_1>10</P_13_1><P_15>12.30</P_15><FaWiersz><NrWierszaFa>1</NrWierszaFa><P_7>MĄKA {$i}</P_7><P_8A>kg</P_8A><P_8B>1</P_8B><P_9A>10</P_9A><P_11>10</P_11><P_12>23</P_12></FaWiersz></Fa></Faktura>";
        return $number;
    };
    // 120 factures sur 60 jours : bien plus que les 30 derniers jours et que 4 pages de 25.
    for ($i = 1; $i <= 120; $i++) $add($i, (int) (60 * 1440 * (121 - $i) / 120), (int) (60 * (121 - $i) / 120));
    $hwm = time() - 300;
    $fake->hwm = gmdate(DATE_ATOM, $hwm);
    $count = fn(): int => (int) $pdo->query('SELECT COUNT(*) FROM n_inv')->fetchColumn();
    $until = fn(): ?string => $pdo->query("SELECT stored_until FROM n_ksef_purchase_sync WHERE environment = 'production'")->fetchColumn() ?: null;
    $r = $svc->ksefSync($ctx);
    check($r['found'] === 120 && count($r['imported']) === 50 && $r['more'] === 70 && $r['errors'] === [] && $r['from'] <= $day(-88), 'first « Pobierz nowe » : 89 days read, oldest 50 imported, 70 announced');
    check($until() < gmdate('Y-m-d H:i:s', time() - 86400), 'the restart point stays before what is not imported yet');
    $limited = 0;
    $third = $fake->purchases[52]['ksefNumber'];
    $fake->fail['#^GET /invoices/ksef/' . $third . '#'] = $fake->error(429, '', ['retry-after' => '900']);
    $r = $svc->ksefSync($ctx);
    check(count($r['imported']) === 2 && count($r['errors']) === 1 && str_contains($r['errors'][0]['message'], 'za 15 min') && $count() === 52, 'KSeF limit reached : stops there and says when to try again');
    $svc->ksefSync($ctx);
    $r = $svc->ksefSync($ctx);
    check($count() === 120 && $r['more'] === 0 && $until() === gmdate('Y-m-d H:i:s', $hwm), 'following clicks import everything, then the restart point is the KSeF high-water mark');
    // Enregistrée après le dernier passage, mais émise 40 jours plus tôt : l'ancienne recherche par date d'émission la perdait.
    $late = $add(500, 1, 40);
    $broken = $add(501, 1, 1, '<Inny/>');
    $fake->hwm = gmdate(DATE_ATOM);
    $r = $svc->ksefSync($ctx);
    check($r['found'] === 2 && count($r['imported']) === 1 && $pdo->query("SELECT COUNT(*) FROM n_inv WHERE ksef_number = '{$late}'")->fetchColumn() == 1, 'an invoice issued long ago but registered today is imported');
    check($r['errors'] === [['ksef_number' => $broken, 'message' => 'NOT_KSEF_XML']] && $svc->ksefSync($ctx)['errors'] === [], 'an unreadable file is reported once with its number and does not block the next ones');
    $r = $svc->ksefSync($ctx);
    check($r['found'] === 0 && $r['imported'] === [], 'nothing new : nothing done');

    $_SESSION['USER'] = ['id' => 1];
    $r = $svc->ksefSearch(['from' => $day(-85), 'to' => $day(0)], $ctx);
    check(count($r['invoices']) === 122, 'search by period returns every invoice (was cut at 100)');
    $viewer = $c->get(KsefPurchaseInvoiceService::class);
    $seen = [];
    for ($page = 0; $page < 10; $page++) {
        $p = $viewer->list(['from' => $day(-80), 'to' => $day(0), 'pageOffset' => $page]);
        $seen = [...$seen, ...array_column($p['invoices'], 'ksefNumber')];
        if (!$p['hasMore']) break;
    }
    check(count($seen) === 122 && count(array_unique($seen)) === 122 && $page === 4, 'viewer : pageOffset is a page number, 5 pages of 25, no invoice skipped');
    $view = (string) file_get_contents(__DIR__ . '/../App/Views/settings/ksef_purchase_invoices.view.php');
    check(!str_contains($view, 'offset += invoices.length') && is_file(__DIR__ . '/../public/assets/js/ksef-pdf-generator/ksef-fe-invoice-converter.min.js') && is_file(__DIR__ . '/../public/assets/js/ksef-pdf-generator/LICENSE'), 'viewer : next page, PDF generator delivered with its licence');
    echo "ksef_purchases_settings_test: OK ({$n})\n";
} finally {
    $pdo->exec("DROP DATABASE IF EXISTS {$testDb}");
}
