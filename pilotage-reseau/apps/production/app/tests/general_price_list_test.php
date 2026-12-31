<?php
// Cennik ogólny : ceny standardowe albo ceny netto obowiązujące dziś w sklepie klienta ; pliki JSON, CSV i PDF. Bez bazy i sieci.
// Uruchomienie : php tests/general_price_list_test.php

require __DIR__ . '/../public/vendor/autoload.php';

use App\Core\Web\PageAccess;
use App\Controllers\Web\Product\Price\PriceListController;
use App\Models\Client\PriceList\PriceListItemModel;
use App\Repositories\Client\ClientRepository;
use App\Services\Client\PriceList\ExternalPriceListService;
use App\Services\Product\Price\GeneralPriceListPdfService;
use App\Services\Product\Price\GeneralPriceListService;
use App\Services\Product\ProductService;

function checkPrice(bool $ok): void
{
    if (!$ok) throw new RuntimeException('Unexpected price-list result');
}

$clients = new class extends ClientRepository {
    public function __construct() {}
    public function getActive(): array
    {
        return [
            ['id' => 1, 'company' => 'Local'],
            ['id' => 2, 'company' => 'Sklep', 'franchisee_uid' => 'shop',
                'credentials' => json_encode(['webhooks_base_url' => 'https://example.test', 'secret' => str_repeat('a', 64)])],
        ];
    }
};
$products = new class extends ProductService {
    public function __construct() {}
    public function getFiltered(bool $includeInactive, bool $includeZeroPrice): array
    {
        $rows = [];
        foreach ([10 => 0, 20 => 99, 30 => 99, 40 => 99, 50 => 99] as $id => $price) {
            if ($includeZeroPrice || $price) {
                $rows[] = ['id' => $id, 'name' => 'Produkt ' . $id, 'active' => 1, 'standard_price' => $price,
                    'ppc' => [10 => '24', 20 => 0, 40 => null][$id] ?? null];
            }
        }
        return $rows;
    }
};
$external = new class($clients) extends ExternalPriceListService {
    public int $calls = 0;
    public array $items = [];
    public function getPriceListForClientByDate($clientId, $date = null)
    {
        checkPrice($clientId === 2 && $date === date('Y-m-d'));
        $this->calls++;
        return $this->items;
    }
};
$service = new GeneralPriceListService($clients, $products, $external);
checkPrice($service->clientOptions() === [2 => 'Sklep (#2)']);
checkPrice(count($service->forExport(null, false, false)) === 4);
try {
    $service->forExport('1', false, false);
    checkPrice(false);
} catch (InvalidArgumentException $expected) {}
checkPrice($external->calls === 0);
try {
    $service->forExport('2', false, false);
    checkPrice(false);
} catch (RuntimeException $expected) {
    checkPrice($expected->getCode() === 502);
}
foreach ([10 => 12, 20 => 0, 30 => 0, 40 => 5, 60 => 7] as $sku => $net) {
    $external->items[] = new PriceListItemModel([
        'id_product' => $sku, 'sku' => (string)$sku, 'price_net' => $net, 'vat_rate' => 20,
        'product_name' => 'Produkt', 'package_size' => 1, 'package_unit' => 'pcs',
        'is_active' => (int)($sku !== 40), 'valid_from' => $sku === 30 ? null : '2025-01-01',
    ]);
}
$rows = $service->forExport('2', false, false);
checkPrice(array_column($rows, 'id') === [10] && $rows[0]['standard_price'] === 12.0 && $rows[0]['gross_price'] === 14.4);
checkPrice(array_column($service->forExport('2', true, true), 'id') === [10, 20, 40]);
checkPrice($external->calls === 3);
// Sklep podaje package_size = 1 : liczba sztuk w kartonie pochodzi nadal z ERP.
$controller = new ReflectionClass(PriceListController::class);
$export = $controller->newInstanceWithoutConstructor();
foreach ([null, '2'] as $clientId) {
    $rows = $service->forExport($clientId, true, true);
    $expected = $clientId === null ? [24, 0, null, null, null] : [24, 0, null];
    $json = $controller->getMethod('generalPriceJson')->invoke($export, $rows);
    $items = json_decode($json, true, 512, JSON_THROW_ON_ERROR)['products'];
    checkPrice(array_column($items, 'pieces_per_carton') === $expected);
    checkPrice(array_column($items, 'pack_quantity_in_base_unit') === array_map(fn($n) => $n ?? 1, $expected));

    $csv = $controller->getMethod('generalPriceCsv')->invoke($export, $rows, $clientId !== null);
    $lines = explode("\n", trim($csv));
    $header = str_getcsv(array_shift($lines), ';');
    $column = array_search('Sztuk w kartonie', $header, true);
    checkPrice($column !== false);
    checkPrice(array_map(fn($line) => str_getcsv($line, ';')[$column], $lines) === array_map('strval', $expected));
}

// PDF : tytuł i podpis z nazwą klienta, kolumna kartonu, bez błędu dla nieznanego kartonu.
if (!defined('ROOT')) define('ROOT', '');
foreach ([null, 'Sklep (#2)'] as $label) {
    $file = (new GeneralPriceListPdfService())->generate($service->forExport($label ? '2' : null, true, true), $label)['file_string'];
    checkPrice(str_starts_with($file, '%PDF'));
    if ($dir = getenv('PRICE_PDF_DIR')) file_put_contents($dir . '/cennik' . ($label ? '_klient' : '') . '.pdf', $file);
}

// Cały eksport przez kontroler : nazwa pliku, brak zapisu w pamięci przeglądarki, komunikaty błędów, prawo do cennika.
$controller->getProperty('generalPrices')->setValue($export, $service);
$controller->getProperty('generalPriceListPdfService')->setValue($export, new GeneralPriceListPdfService());
$get = function (array $query, string $format = 'CSV') use ($export) {
    $_GET = $query;
    return $export->{'ajaxExportGeneralPriceList' . $format}();
};
$today = date('Y-m-d');
$response = $get(['client_id' => '2']);
checkPrice($response->getStatusCode() === 200 && str_contains($response->headers->get('Content-Disposition'), "cennik_klient_2_$today.csv"));
checkPrice(str_contains($response->headers->get('Cache-Control'), 'no-store') && str_contains($response->getContent(), 'Cena netto klienta (EUR)'));
checkPrice(str_contains($get([])->headers->get('Content-Disposition'), "cennik_ogolny_$today.csv") && str_contains($get([])->getContent(), 'Cena standardowa (EUR)'));
checkPrice($get(['client_id' => '1'], 'JSON')->getStatusCode() === 400);
$external->items = [];
checkPrice($get(['client_id' => '2'], 'PDF')->getStatusCode() === 502);
$calls = $external->calls;
PageAccess::$checker = fn(string $path) => false;
checkPrice($get(['client_id' => '2'])->getStatusCode() === 403 && $external->calls === $calls);
checkPrice($get([])->getStatusCode() === 200); // cennik standardowy : prawa bez zmian
PageAccess::$checker = null;

// Strona : trzy przyciski, jedno pobieranie, wybór klienta zabezpieczony.
$view = file_get_contents(__DIR__ . '/../App/Views/product/price/general_price_list.view.php');
foreach (['pdf', 'json', 'csv'] as $format) checkPrice(str_contains($view, "exportPriceList(this, '$format')"));
checkPrice(str_contains($view, 'htmlspecialchars($label)') && str_contains($view, '$editInCard') && !str_contains($view, 'exportGeneralPriceList'));
echo "OK\n";
