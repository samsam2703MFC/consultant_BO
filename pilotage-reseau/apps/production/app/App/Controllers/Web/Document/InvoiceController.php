<?php
namespace App\Controllers\Web\Document;

use App\Core\Web\BaseController;
use App\Services\Client\ClientService;
use App\Services\Client\PriceList\ExternalPriceListService;
use App\Services\Client\PriceList\PriceListService;
use App\Services\Document\InvoiceService;
use App\Services\Product\ProductService;
use App\Repositories\Document\InvoicePrefillRepository;
use Symfony\Component\HttpFoundation\Response;

class InvoiceController extends BaseController
{
    public function __construct(
        private ClientService $clientService,
        private ProductService $productService,
        private InvoiceService $invoiceService,
        private PriceListService $priceListService,
        private InvoicePrefillRepository $prefill,
    ) {
    }

    public function create($id)
    {
        try {
            $priceList = $this->priceListService->getPriceListByClient($id);
        } catch (\App\Exceptions\CustomException $e) {
            if ($e->getMessage() === 'MISSING_CLIENT') throw $e;
            // Cennik franczyzy (panel) niedostępny : faktura dalej możliwa, z cenami ERP do sprawdzenia.
            error_log('[invoice create] price list: ' . $e->getMessage());
            $priceList = $this->priceListService->local((int) $id);
            $this->errors[] = 'Cennik sklepu jest teraz niedostępny : ceny pochodzą z cennika klienta w ERP albo z cennika standardowego. Sprawdź je przed zapisem.';
        }
        $active = [];
        foreach ($priceList as $price){
            if($price->getIsActive()){
                $active[] = $price;
            }
        }
        $data['price_list'] = $active;
        $data['id_client'] = $id;
        $data['products'] = $this->productService->getAll();
        $data['client'] = $this->clientService->getById($id);
        // P10 : faktura « inna » wypełniona z zamówienia (?order=) albo z WZ (?wz=) klienta — ceny i VAT z cennika klienta.
        $data['recent_orders'] = $this->prefill->recentOrders((int) $id);
        $data['recent_wz'] = $this->prefill->recentWz((int) $id);
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' && (!empty($_GET['order']) || !empty($_GET['wz']))) {
            $source = !empty($_GET['order']) ? $this->prefill->fromOrder((int) $_GET['order'], (int) $id) : $this->prefill->fromWz((int) $_GET['wz'], (int) $id);
            if ($source === null) {
                $this->errors[] = 'Dokument nie należy do tego klienta albo nie istnieje.';
            } else {
                $prices = [];
                foreach ($active as $price) $prices[(int) $price->getIdProduct()] = $price;
                $agreed = fn($id) => isset($prices[$id]) && $prices[$id]->getPriceSource() !== 'standard';
                $lines = [];
                foreach ($source['lines'] as $l) {
                    $pl = $prices[(int) $l['id_product']] ?? null;
                    $lines[(int) $l['id_product']] = [
                        'id' => (int) $l['id_product'], 'product_name' => $l['name'], 'quantity' => (int) $l['quantity'],
                        // Bez ceny klienta : najpierw cena zapisana na zamówieniu, potem standardowa.
                        'single_price' => !$agreed((int) $l['id_product']) && (float) ($l['price'] ?? 0) > 0 ? round((float) $l['price'], 2) : round((float) ($pl ? $pl->getPriceNet() : 0), 2),
                        'tax_perc' => $pl ? (float) $pl->getVatRate() : 0, 'ppc' => $pl ? (int) $pl->getPackageSize() : (int) ($l['ppc'] ?? 0),
                    ];
                }
                $data['old_values'] = ['invoice_product' => $lines];
                $data['prefill_label'] = $source['label'];
                $data['prefill_missing_price'] = count(array_filter($lines, fn($l) => !$agreed($l['id'])));
            }
        }

        if($_SERVER['REQUEST_METHOD'] == "POST"){
            $data['old_values'] = $_POST;
            $_POST['id_client'] = $id;
            $result = $this->handleAction(function () {
                $this->invoiceService->insertNewInvoice($_POST);
                header('Location: ' . ROOT . '/invoice-documents');
                exit;
            }, default: false);
            // Powód odmowy na ekranie : wcześniej strona wracała bez słowa.
            $code = (int) ($result['code'] ?? 500);
            $this->errors[] = $code >= 500 || empty($result['error']) ? 'Faktura nie została zapisana. Spróbuj ponownie ; jeśli błąd się powtarza, zgłoś go administratorowi.' : $result['error'];
            $data['ask_zero'] = $code === InvoiceService::ZERO_PRICE || !empty($_POST['confirm_zero']);
            $data['ask_duplicate'] = $code === InvoiceService::DUPLICATE || !empty($_POST['confirm_duplicate']);
        }

        $this->view('document/invoice/new', $data);
    }

//    public function newInvoice()
//    {
//        $data['customers'] = $this->clientService->getActive();
//        $data['products'] = $this->productService->getAll();
//        $data['price_list'] = $this->externalPriceListService->getPriceListForClientByDate();
//        if($_SERVER['REQUEST_METHOD'] == "POST"){
//            $this->handleAction(function () {
//                $this->invoiceService->insertNewInvoice($_POST);
//                header('Location: ' . ROOT . '/invoice-documents');
//                exit;
//            }, default: false);
//        }
//
//        $this->view('document/invoice/new', $data);
//    }

    public function overview()
    {
        $data['existed_invoices'] = $this->invoiceService->getExisted();
        $data['clients'] = $this->clientService->getActive();
        $this->view('document/invoice/overview', $data);
    }

    public function ajaxGenerateDocument($id)
    {

        $respDoc = $this->handleAction(function () use ($id) {
            return $this->invoiceService->generateDocumentPDF($id);
        }, default: false);


        if (empty($respDoc['file_string'])) {
            return $this->fileError($respDoc, 'Nie udało się utworzyć faktury PDF.');
        }

        $pdfData  = $respDoc['file_string'];

        $filename = htmlspecialchars($respDoc['filename']);

        return new Response(
            $pdfData,
            200,
            [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => "attachment; filename={$filename}",
                'Content-Length'      => strlen($pdfData),
            ]
        );
    }
}