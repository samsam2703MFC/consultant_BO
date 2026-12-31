<?php

namespace App\Services\Document;

use App\Core\TransactionManager;
use App\Exceptions\CustomException;
use App\Interfaces\IDocument;
use App\Repositories\Client\ClientRepository;
use App\Repositories\Company\ErpCompanyDataRepository;
use App\Repositories\Document\Invoice\InvoiceProductRepository;
use App\Repositories\Document\Invoice\InvoiceRepository;
use App\Services\Utils\DocumentLabels;
use App\Services\Utils\TCPDFService;

class InvoiceService implements IDocument
{
    private InvoiceRepository $invoiceRepository;
    private TransactionManager $transactionManager;
    private ClientRepository $clientRepository;
    private ErpCompanyDataRepository $erpCompanyDataRepository;
    private InvoiceProductRepository $invoiceProductRepository;

    public function __construct(
        InvoiceRepository        $invoiceRepository,
        TransactionManager       $transactionManager,
        ClientRepository         $clientRepository,
        ErpCompanyDataRepository $erpCompanyDataRepository,
        InvoiceProductRepository $invoiceProductRepository
    )
    {
        $this->invoiceRepository = $invoiceRepository;
        $this->transactionManager = $transactionManager;
        $this->clientRepository = $clientRepository;
        $this->erpCompanyDataRepository = $erpCompanyDataRepository;
        $this->invoiceProductRepository = $invoiceProductRepository;
    }

    /**
     * Nowa faktura : linie sprawdzone, numer i zapis pod blokadą (dwie osoby naraz = dwa różne numery).
     * confirm_zero = cena 0 potwierdzona ; confirm_duplicate = druga taka sama faktura potwierdzona.
     */
    public function insertNewInvoice($data)
    {
        $lines = self::lines($data);
        return $this->invoiceRepository->withNumberLock(fn() => $this->transactionManager->execute(function () use ($data, $lines) {
            $erp_company_data = $this->erpCompanyDataRepository->first(['id' => 1]);
            $customer_data = $this->clientRepository->first(['id' => $data['id_client']]);
            if (!$erp_company_data) throw new CustomException('Brak danych firmy w ustawieniach : uzupełnij je przed wystawieniem faktury.', 'errors', 409);
            if (!$customer_data) throw new CustomException('Nie znaleziono klienta.', 'errors', 404);
            if ($customer_data['tax_number'] === null) throw new CustomException('Uzupełnij NIP / VAT w karcie klienta, potem wystaw fakturę.', 'errors', 422);

            if (empty($data['confirm_duplicate'])) {
                $twin = $this->invoiceRepository->recentTwin((int) $customer_data['id'], $lines);
                if ($twin !== null) {
                    throw new CustomException("Taka sama faktura została zapisana przed chwilą ({$twin}). Druga nie powstała. Jeśli ma powstać, zaznacz « Wystaw drugą taką samą fakturę ».", 'errors', self::DUPLICATE);
                }
            }
            $invNum = $this->invoiceRepository->getInvoiceNumer((int) date('Y'));

            $resInsert = $this->invoiceRepository->insert([
                "doc_num" => $invNum,
                "id_customer" => $customer_data['id'],
                "consignor_name" => $erp_company_data['proforma_company_name'],
                "consignor_address_1" => $erp_company_data['proforma_company_address_1'],
                "consignor_address_2" => $erp_company_data['proforma_company_address_2'],
                "consignor_nip" => $erp_company_data['proforma_company_nip'],
                "consignor_bank" => $erp_company_data['proforma_company_bank'],
                "consignor_swift" => $erp_company_data['proforma_company_swift'],
                "consignee_name" => $customer_data['company'],
                "consignee_address_1" => $customer_data['fac_street'] . " " . $customer_data['fac_street_num'],
                "consignee_address_2" => $customer_data['fac_zip'] . " " . $customer_data['fac_town'],
                "consignee_nip" => $customer_data['tax_number'],
                "invoiced_date" => date("Y-m-d"),
            ]);
            if (!$resInsert) {
                throw new CustomException('Nie udało się zapisać faktury. Spróbuj ponownie.', 'errors', 500);
            }
            $inserted_invoice_id = $resInsert;

            foreach ($lines as $productId => $product) {
                $resInsertProduct = $this->invoiceProductRepository->insertSelect([
                    "id_document_invoice" => $inserted_invoice_id,
                    "quantity" => $product['quantity'],
                    "single_price" => $product['single_price'],
                    "tax_perc" => $product['tax_perc'],
                    "ppc" => $product['ppc'],
                    "id_product" => $productId
                ]);
                if (!$resInsertProduct) {
                    throw new CustomException("Nie udało się zapisać produktu {$product['name']} : faktura nie powstała. Spróbuj ponownie.", 'errors', 500);
                }
            }

            return $inserted_invoice_id;
        }));
    }

    /** Kod odmowy, po której formularz pokazuje potwierdzenie. */
    public const DUPLICATE = 409;
    public const ZERO_PRICE = 428;

    /**
     * Linie formularza sprawdzone przed zapisem : bez tego puste pole dawało 0 kartonów albo cenę 0 na fakturze.
     * @return array<int, array{name: string, quantity: int, single_price: string, tax_perc: int, ppc: int}> produkt => linia
     */
    private static function lines(array $data): array
    {
        $rows = is_array($data['invoice_product'] ?? null) ? $data['invoice_product'] : [];
        if (!$rows) throw new CustomException('Dodaj co najmniej jeden produkt do faktury.', 'errors', 422);
        $number = static function ($value): ?float {
            $value = is_scalar($value) ? str_replace([' ', "\u{00A0}", ','], ['', '', '.'], trim((string) $value)) : '';
            return is_numeric($value) ? (float) $value : null;
        };
        $lines = [];
        $zero = [];
        foreach ($rows as $row) {
            $id = (int) ($row['id'] ?? 0);
            $name = trim((string) ($row['product_name'] ?? '')) ?: "#{$id}";
            if ($id <= 0) throw new CustomException('Jedna linia nie ma produktu : usuń ją i dodaj ponownie.', 'errors', 422);
            if (isset($lines[$id])) throw new CustomException("Produkt {$name} jest na fakturze dwa razy : zostaw jedną linię.", 'errors', 422);
            $quantity = $number($row['quantity'] ?? null);
            if ($quantity === null || $quantity <= 0 || floor($quantity) !== $quantity) throw new CustomException("{$name} : podaj całkowitą liczbę kartonów większą od 0.", 'errors', 422);
            $price = $number($row['single_price'] ?? null);
            if ($price === null || $price < 0) throw new CustomException("{$name} : podaj cenę za karton.", 'errors', 422);
            $vat = $number($row['tax_perc'] ?? 0);
            if ($vat === null || $vat < 0 || $vat > 100 || floor($vat) !== $vat) throw new CustomException("{$name} : stawka VAT to liczba całkowita od 0 do 100.", 'errors', 422);
            $ppc = $number($row['ppc'] ?? null);
            if ($ppc === null || $ppc < 0 || floor($ppc) !== $ppc) throw new CustomException("{$name} : podaj liczbę sztuk w kartonie.", 'errors', 422);
            if (round($price, 2) == 0.0) $zero[] = $name;
            $lines[$id] = ['name' => $name, 'quantity' => (int) $quantity, 'single_price' => number_format($price, 2, '.', ''), 'tax_perc' => (int) $vat, 'ppc' => (int) $ppc];
        }
        if ($zero && empty($data['confirm_zero'])) {
            throw new CustomException('Cena 0 : ' . implode(', ', $zero) . '. Popraw cenę albo zaznacz, że te produkty są bezpłatne.', 'errors', self::ZERO_PRICE);
        }
        return $lines;
    }

    /** Korekty kwoty wpisane ręcznie dla pojedynczych faktur (numer => kwota). */
    private const MANUAL_CORRECTIONS = ['FAC-00006/2026' => -115.0];

    /** Kwota brutto faktury, jak w PDF (VAT i ręczna korekta). */
    public static function grossTotal(array $invoice, array $products): float
    {
        return round(array_sum(array_column(self::documentLines($products), 'gross')) + (self::MANUAL_CORRECTIONS[$invoice['doc_num'] ?? ''] ?? 0.0), 2);
    }

    /** Linie dokumentu PDF z netto, VAT i brutto. */
    private static function documentLines(array $products): array
    {
        $lines = [];
        foreach ($products as $item) {
            $net = (float) $item['single_price'] * (float) $item['quantity'];
            $vat = (float) $item['tva_perc'] != 0 ? $net * ((float) $item['tva_perc'] / 100) : 0.0;
            $lines[] = ['code' => $item['id_product'], 'name' => $item['product_name'], 'stat' => '', 'quantity' => $item['quantity'],
                'price' => $item['single_price'], 'net' => $net, 'vat_rate' => $item['tva_perc'], 'vat' => $vat, 'gross' => $net + $vat,
                'weight' => (float) $item['quantity'] * (float) $item['single_weight'], 'ppc' => $item['ppc'],
                'price_piece' => (float) $item['ppc'] == 0 ? 0 : (float) $item['single_price'] / (float) $item['ppc']];
        }
        return $lines;
    }

    public function renderDocument(TCPDFService $pdf, array $data): TCPDFService
    {
        $invoice = $data['invoiceData'];
        $lang = $data['lang'] ?? 'fr';
        $P = fn(string $key) => DocumentLabels::pair($key, $lang);

        $lines = self::documentLines((array) $data['invoiceProductData']);

        return InvoiceLayout::render($pdf, [
            'title_key' => 'doc_invoice',
            'number' => $invoice['doc_num'],
            'issue_date' => $invoice['invoiced_date'],
            'delivery_date' => $invoice['invoiced_date'],
            'lang' => $lang,
            'company_line' => DocumentLabels::companyLine($invoice),
            'seller' => ['name' => $invoice['consignor_name'],
                'lines' => [$invoice['consignor_address_1'], $invoice['consignor_address_2'], 'NIP: ' . DocumentLabels::taxId($invoice['consignor_nip'])]],
            'buyer' => ['name' => $invoice['consignee_name'],
                'lines' => [$invoice['consignee_address_1'], $invoice['consignee_address_2'], 'NIP/TVA: ' . $invoice['consignee_nip']]],
            'payment' => [
                [$P('payment'), $P('payment_proforma')],
                [$P('bank'), (string) $invoice['consignor_bank']],
                [$P('swift'), (string) $invoice['consignor_swift']],
                [$P('payment_reference'), (string) $invoice['doc_num']],
            ],
            'correction' => self::MANUAL_CORRECTIONS[$invoice['doc_num']] ?? 0.0,
        ], $lines);
    }

    public function buildDocumentFromId(TCPDFService $pdf, int $id): array
    {
        $invoiceData = $this->invoiceRepository->first(['id' => $id]);
        if (!$invoiceData) {
            throw new CustomException("INVOICE_NOT_FOUND", 'errors', 404);
        }

        $invoiceProductData = $this->invoiceProductRepository->getByInvoiceId($id);
        if (!$invoiceProductData) {
            throw new CustomException("INVOICE_PRODUCTS_NOT_FOUND", 'errors', 404);
        }

        $this->renderDocument($pdf, [
            'invoiceData' => $invoiceData,
            'invoiceProductData' => $invoiceProductData,
            'lang' => $this->clientRepository->communicationLang((int) $invoiceData['id_customer'])
        ]);

        return ['file_string' => $pdf, "filename" => 'FAKTURA_' . $invoiceData['doc_num'] . '.pdf'];
    }

    public function generateDocumentPDF(int $id): array
    {
        $pdf = new TCPDFService('P', 'mm', 'a4', true, 'UTF-8', false);

        $documentData = $this->buildDocumentFromId($pdf, $id);

        return [
            'filename' => $documentData['filename'],
            'file_string' => $documentData['file_string']->Output('', 'S')
        ];
    }

    public function getExisted()
    {
        return $this->invoiceRepository->getExisted();
    }
}