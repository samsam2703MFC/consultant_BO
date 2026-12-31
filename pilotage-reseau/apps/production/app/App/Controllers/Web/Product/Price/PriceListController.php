<?php

namespace App\Controllers\Web\Product\Price;

use App\Core\Web\BaseController;
use App\Core\Web\JsonErrors;
use App\Core\Web\PageAccess;
use App\Services\Client\ClientService;
use App\Services\Finances\ClientProductPriceService;
use App\Services\Finances\StandardPriceService;
use App\Services\Product\Price\ClientPriceListService;
use App\Services\Product\Price\GeneralPriceListPdfService;
use App\Services\Product\Price\GeneralPriceListService;
use App\Services\Product\ProductService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class PriceListController extends BaseController
{
    use JsonErrors;

    private ClientPriceListService $clientPriceListService;
    private ClientProductPriceService $clientProductPriceService;
    private CLientService $clientService;
    private ProductService $productService;
    private GeneralPriceListPdfService $generalPriceListPdfService;

    public function __construct(
        ClientPriceListService     $clientPriceListService,
        ClientService              $clientService,
        ClientProductPriceService  $clientProductPriceService,
        ProductService             $productService,
        GeneralPriceListPdfService $generalPriceListPdfService,
        private StandardPriceService $standardPriceService,
        private GeneralPriceListService $generalPrices
    )
    {
        $this->clientPriceListService     = $clientPriceListService;
        $this->clientService              = $clientService;
        $this->clientProductPriceService  = $clientProductPriceService;
        $this->productService             = $productService;
        $this->generalPriceListPdfService = $generalPriceListPdfService;
    }

    public function clientOverview()
    {
        $data['rows'] = $this->clientService->getActive();

        $this->view("product/price/client_overview", $data);
    }

    public function clientPriceList($id)
    {
        $data['id_customer'] = $id;
        $data['rows'] = $this->clientProductPriceService->selectProductPriceArrByCustomer($id);
        $data['client'] = $this->clientService->getById($id);

        $this->view("product/price/client_price_list", $data);
    }

    public function generalPriceList()
    {
        $data['rows'] = $this->productService->getAll();
        $data['priceClients'] = $this->generalPrices->clientOptions();

        $this->view("product/price/general_price_list", $data);

    }

    public function raiseAllForClientsPricePanel($idClient)
    {
        $data['id_customer'] = $idClient;

        if ($_SERVER['REQUEST_METHOD'] == "POST") {
            $this->handleAction(function () use ($idClient) {
                $this->clientProductPriceService->increatePriceByPercentage($idClient, $_POST['percentage']);
                header('Location: ' . ROOT . "/clients/{$idClient}/price-list");
                exit;
            }, default: false);
        }

        $this->view("product/price/groupRaising", $data);
    }

    public function ajaxGetPriceListByClientId($id)
    {
        $resp = $this->handleAction(function () use ($id) {
            return $this->clientPriceListService->generateDocumentPDF($id);
        }, default: false);

        if (empty($resp['file_string'])) {
            return $this->fileError($resp, 'Nie udało się utworzyć cennika PDF.');
        }

        $pdfData = $resp['file_string'];
        $filename = htmlspecialchars($resp['filename']);

        return new Response(
            $pdfData,
            200,
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "attachment; filename={$filename}",
                'Content-Length' => strlen($pdfData),
            ]
        );
    }

    public function ajaxUpdateProductPriceForClient($idClient, $idProduct)
    {
        $request = Request::createFromGlobals();
        $data = $this->getJson($request);

        if (empty($data)) {
            return $this->json(['message' => 'Brak danych wejściowych'], 400);
        }

        $success = $this->handleAction(function () use ($idClient, $idProduct, $data) {
            $this->clientProductPriceService->updateForClient($idClient, $idProduct, $data);
            return true;
        }, default: false);

        return $this->handleAjaxResponse($success, 'Aktualizacja powiodła się', 'Nie udało się zaktualizować');
    }

    /** PATCH /ajax/products/{id}/standard-price : cennik ogólny, ceny klientów idących za standardową razem z nią. */
    public function ajaxUpdateStandardPrice($id)
    {
        try {
            $data = $this->getJson(Request::createFromGlobals()) ?: [];
            $userId = user('id');
            $result = $this->standardPriceService->change((int) $id, $data['standard_price'] ?? null, 'general_price_list', $userId ? (int) $userId : null);
            return $this->json(['message' => $result['message'], 'data' => $result]);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    public function ajaxGetProductPriceByClientId($idClient, $idProduct)
    {
        $price = $this->handleAction(function () use ($idClient, $idProduct) {
            return $this->clientProductPriceService->getByClientAndProduct($idClient, $idProduct);
        }, default: false);

        if (($price['ok'] ?? true) === false) {
            return $this->json(['message' => 'Nie udało się pobrać ceny. ' . ($price['message'] ?? '')], $price['code']);
        }

        return $this->json($price);
    }


    public function ajaxGetPriceListByClientCSV($id)
    {
        $respDoc = $this->handleAction(function () use ($id) {
            return $this->clientProductPriceService->getByClientAndProductCSV($id);
        }, default: false);

        if (empty($respDoc['file_string'])) {
            return $this->fileError($respDoc, 'Nie udało się pobrać cennika.');
        }

        $pdfData = $respDoc['file_string'];
        $filename = htmlspecialchars($respDoc['filename']);

        return new Response(
            $pdfData,
            200,
            [
                'Content-Type' => 'text/csv',
                'Content-Disposition' => "attachment; filename={$filename}",
                'Content-Length' => strlen($pdfData),
            ]
        );
    }

    /**
     * AJAX endpoint: Get price list in JSON format
     * GET /ajax/clients/{id}/price-list/json
     */
    public function ajaxGetPriceListByClientJSON($id)
    {
        try {
            $jsonData = $this->handleAction(function () use ($id) {
                return $this->clientProductPriceService->getByClientAndProductJSON($id);
            }, default: false);

            if (!isset($jsonData['client'])) {
                return $this->fileError($jsonData, 'Nie udało się pobrać cennika.');
            }

            // Nazwa pliku
            $client = $jsonData['client'];
            $safeCompany = preg_replace('/[^a-zA-Z0-9_-]/', '_', $client['company']);
            $filename = "price_list_{$safeCompany}_" . date('Ymd_His') . ".json";

            // Zwróć JSON z nagłówkami do pobrania
            return new Response(
                json_encode($jsonData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE),
                200,
                [
                    'Content-Type' => 'application/json',
                    'Content-Disposition' => "attachment; filename={$filename}",
                ]
            );
        } catch (\Exception $e) {
            return $this->json(['error' => $e->getMessage()], 500);
        }
    }

    /*
     * Eksport cennika ogólnego : GET /ajax/products/price-list/{pdf|json|csv}?include_inactive=0&include_zero_price=0
     * &client_id=… (nieobowiązkowe) : ceny netto obowiązujące dziś w sklepie tego klienta zamiast cen standardowych.
     */
    public function ajaxExportGeneralPriceListPDF(): Response
    {
        return $this->exportGeneralPriceList('pdf');
    }

    public function ajaxExportGeneralPriceListJSON(): Response
    {
        return $this->exportGeneralPriceList('json');
    }

    public function ajaxExportGeneralPriceListCSV(): Response
    {
        return $this->exportGeneralPriceList('csv');
    }

    private function exportGeneralPriceList(string $format): Response
    {
        try {
            $query = Request::createFromGlobals()->query;
            $clientId = $query->get('client_id');
            // Adresy /ajax/ nie są sprawdzane w App.php ; ceny konkretnego sklepu tylko dla osób, które widzą cennik ogólny.
            if ($clientId && !PageAccess::visible('/price-lists/general')) {
                return $this->json(['message' => 'Brak dostępu do cennika.'], 403);
            }
            $products = $this->generalPrices->forExport(
                $clientId,
                (bool)(int)$query->get('include_inactive', 0),
                (bool)(int)$query->get('include_zero_price', 0)
            );
            $filename = ($clientId ? 'cennik_klient_' . (int)$clientId . '_' : 'cennik_ogolny_') . date('Y-m-d') . '.' . $format;
            [$type, $content] = match ($format) {
                'pdf' => ['application/pdf', $this->generalPriceListPdfService->generate($products, $clientId ? $this->generalPrices->clientOptions()[$clientId] : null)['file_string']],
                'json' => ['application/json; charset=UTF-8', $this->generalPriceJson($products)],
                'csv' => ['text/csv; charset=UTF-8', $this->generalPriceCsv($products, (bool)$clientId)],
            };

            return new Response($content, 200, [
                'Content-Type'        => $type,
                'Content-Disposition' => 'attachment; filename=' . $filename,
                'Content-Length'      => strlen($content),
                'Cache-Control'       => 'private, no-store',
            ]);
        } catch (\Throwable $e) {
            $status = $e instanceof \InvalidArgumentException ? 400 : $e->getCode();
            if (!in_array($status, [400, 422, 502], true)) {
                error_log('[general-price-list] ' . $e->getMessage());
                return $this->json(['message' => 'Nie udało się wygenerować pliku.'], 500);
            }
            return $this->json(['message' => $e->getMessage()], $status);
        }
    }

    /** Format zgodny z formatem importu (bez sekcji "client"). */
    private function generalPriceJson(array $products): string
    {
        $productList = [];
        foreach ($products as $product) {
            $price = round((float)($product['standard_price'] ?? 0), 2);
            $piecesPerCarton = isset($product['ppc']) ? (int)$product['ppc'] : null;
            $productList[] = [
                'sku'                        => (int)$product['id'],
                'product_name'               => $product['name'] ?? '',
                'gross_price'                => $product['gross_price'] ?? $price,
                'net_price'                  => $price,
                'pieces_per_carton'          => $piecesPerCarton, // null = nieznane
                'pack_quantity_in_base_unit' => $piecesPerCarton ?? 1, // wartość domyślna oczekiwana przez dotychczasowe importy
                'is_available'               => (int)($product['active'] ?? 1),
            ];
        }

        return json_encode([
            'meta'     => [
                'generated_at'   => date('Y-m-d H:i:s'),
                'currency'       => 'EUR',
                'products_count' => count($productList),
            ],
            'products' => $productList,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    private function generalPriceCsv(array $products, bool $clientPrices): string
    {
        $handle = fopen('php://temp', 'r+');

        // BOM UTF-8 dla poprawnego otwarcia w Excelu
        fputs($handle, "\xEF\xBB\xBF");

        // « Sztuk w kartonie » na końcu : kolumny czytane według pozycji się nie przesuwają
        fputcsv($handle, ['ID', 'Nazwa produktu', 'Kategoria', 'Sekcja', 'Aktywny',
            $clientPrices ? 'Cena netto klienta (EUR)' : 'Cena standardowa (EUR)', 'Sztuk w kartonie'], ';');

        foreach ($products as $product) {
            fputcsv($handle, [
                $product['id'],
                $product['name'],
                $product['category_name'] ?? '',
                $product['section_name']  ?? '',
                (int)($product['active'] ?? 1) ? 'Tak' : 'Nie',
                number_format((float)($product['standard_price'] ?? 0), 2, '.', ''),
                $product['ppc'] ?? '',
            ], ';');
        }

        rewind($handle);
        $csvContent = stream_get_contents($handle);
        fclose($handle);

        return $csvContent;
    }

    public function ajaxChangeAvailabilityStatusForClient($idClient, $idProduct)
    {

        $request = Request::createFromGlobals();
        $data = $this->getJson($request);

        if (empty($data)) {
            return $this->json(['message' => 'Brak danych wejściowych'], 400);
        }

        $success = $this->handleAction(function () use ($idClient, $idProduct, $data) {
            $this->clientProductPriceService->updateAvailable($idClient, $idProduct, $data);
            return true;
        }, default: false);

        return $this->handleAjaxResponse($success, 'Aktualizacja powiodła się', 'Nie udało się zaktualizować');
    }
}