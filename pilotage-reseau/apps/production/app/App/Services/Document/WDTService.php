<?php

namespace App\Services\Document;

use App\Exceptions\CustomException;
use App\Interfaces\IDocument;
use App\Repositories\Document\Wdt\WDTProductRepository;
use App\Repositories\Document\Wdt\WDTRepository;
use App\Repositories\Document\Wz\WZRepository;
use App\Repositories\Ksef\KsefSubmissionRepository;
use App\Services\Ksef\KsefQrCodeService;
use App\Repositories\Client\ClientRepository;
use App\Repositories\Workshop\ParamRepository;
use App\Services\Utils\DocumentLabels;
use App\Services\Utils\TCPDFService;

class WDTService implements IDocument
{
    /** Numer rejestrowy BDO wydającego : ustawienie company.bdo_number, wartość domyślna gdy go nie ma. */
    public const BDO = '000507840';
    public const BDO_PARAM = 'company.bdo_number';

    private WDTRepository $wdtRepository;
    private WDTProductRepository $wdtProductRepository;
    private KsefSubmissionRepository $ksefSubmissions;
    private KsefQrCodeService $ksefQrCodes;

    public function __construct(
        WDTRepository        $wdtRepository,
        WDTProductRepository $wdtProductRepository,
        KsefSubmissionRepository $ksefSubmissions,
        KsefQrCodeService $ksefQrCodes,
        private ClientRepository $clientRepository,
        private ParamRepository $params,
        private DifferenceRebuildService $differences
    )
    {
        $this->wdtRepository = $wdtRepository;
        $this->wdtProductRepository = $wdtProductRepository;
        $this->ksefSubmissions = $ksefSubmissions;
        $this->ksefQrCodes = $ksefQrCodes;
    }

    /** Numer BDO na dokumentach (faktura WDT, zestawienie opakowań). */
    public static function bdoNumber(ParamRepository $params): string
    {
        $number = trim($params->get(self::BDO_PARAM, self::BDO));
        return preg_match('/^\d{9}$/', $number) ? $number : self::BDO;
    }

    public function getById($id)
    {
        return $this->wdtRepository->first(['id' => $id]);
    }

    public function renderDocument(TCPDFService $pdf, array $data): TCPDFService
    {
        $wdt = $data['wdtData'];
        $lang = $data['lang'] ?? 'fr';
        $P = fn(string $key) => DocumentLabels::pair($key, $lang);
        $cur = strtoupper((string) ($wdt['currency'] ?? 'EUR')) === 'EUR' || empty($wdt['currency']) ? '€' : strtoupper((string) $wdt['currency']);

        // Wiersze jak w XML KSeF (KsefWdtInvoiceXmlMapper) : kolejność id = NrWierszaFa, stawka zawsze « 0 WDT »
        // (P_12), więc VAT 0 i brutto = netto, także gdy cennik klienta podał stawkę VAT.
        $items = array_values((array) $data['wdtProductData']);
        usort($items, fn($x, $y) => (int) ($x['id'] ?? 0) <=> (int) ($y['id'] ?? 0));
        $lines = [];
        foreach ($items as $item) {
            $lines[] = ['code' => $item['id_product'], 'name' => $item['name'], 'stat' => $item['code'], 'quantity' => $item['quantity'],
                'price' => $item['price_carton'], 'net' => $item['total_net'], 'vat_rate' => 0, 'vat_label' => '0 WDT', 'vat' => 0.0,
                'gross' => $item['total_net'], 'weight' => $item['weight_carton_total'], 'ppc' => $item['ppc'], 'price_piece' => $item['price_per_piece']];
        }

        $bdo = self::bdoNumber($this->params);
        $submission = $data['ksefSubmission'] ?? [];
        $qrUrl = $this->ksefQrUrl($wdt, $submission);
        return InvoiceLayout::render($pdf, [
            'title_key' => 'doc_wdt',
            'number' => $wdt['doc_num'],
            'issue_date' => $wdt['invoiced_date'] ?: $wdt['established_date'],
            'delivery_date' => $wdt['shipping_date'],
            'lang' => $lang,
            'currency' => $cur,
            'company_line' => DocumentLabels::companyLine($wdt, 'consignor', ['BDO ' . $bdo]),
            'seller' => ['name' => $wdt['consignor_name'],
                'lines' => [$wdt['consignor_address_1'], $wdt['consignor_address_2'], 'BDO: ' . $bdo, 'NIP: ' . DocumentLabels::taxId($wdt['consignor_nip'])]],
            'buyer' => ['name' => $wdt['consignee_name'],
                'lines' => [$wdt['consignee_address_1'], $wdt['consignee_address_2'], 'NIP/TVA: ' . $wdt['consignee_nip']]],
            'payment' => [
                [$P('pallets'), (string) $wdt['palette_nums']],
                [$P('payment'), $P('payment_proforma')],
                [$P('bank'), (string) $wdt['consignor_bank']],
                [$P('swift'), (string) $wdt['consignor_swift']],
            ],
            'note' => !empty($data['beforeKsef']) ? $P('before_ksef') : '',
            'qr' => $qrUrl ? fn(TCPDFService $pdf, float $top) => $this->drawKsefQr($pdf, $qrUrl, (($submission['environment'] ?? 'test') === 'test' ? 'TEST ' : '') . 'KSeF: ' . $submission['ksef_number'], $top) : null,
        ], $lines);
    }

    public function buildDocumentFromId(TCPDFService $pdf, int $id): array
    {
        $wdtData = $this->wdtRepository->first(['id' => $id]);
        if (!$wdtData) {
            throw new CustomException("WDT_NOT_FOUND", 'errors', 404);
        }

        $wdtProductData = $this->wdtProductRepository->getByIdWdt($wdtData['id']);
        if (!$wdtProductData) {
            throw new CustomException("WDT_NOT_FOUND", 'errors', 404);
        }

        $submission = $this->ksefSubmissions->findByWdtId((int)$wdtData['id']);
        $this->renderDocument($pdf, [
            'wdtData' => $wdtData,
            'wdtProductData' => $wdtProductData,
            'ksefSubmission' => $submission,
            'beforeKsef' => $this->awaitsKsef($wdtData, $submission),
            'lang' => $this->clientRepository->communicationLang((int) $wdtData['id_customer'])]);

        return ['file_string' => $pdf, "filename" => DocumentLabels::fileName('WDT_' . $wdtData['doc_num'] . '.pdf')];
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

    public function updateProduct($idWDT, $idProduct, $data)
    {
        $price = WDTProductRepository::price($data['price_carton'] ?? null);
        $old = isset($data['old_price']) ? WDTProductRepository::price($data['old_price']) : null;
        return $this->wdtProductRepository->updatePrice((int) $idWDT, (int) $idProduct, $price, $old, function () use ($idWDT): void {
            // Odczyt po blokadzie wiersza ksef_submission : wysyłka zaczęta w tej samej chwili też blokuje zmianę.
            $submission = $this->ksefSubmissions->findByWdtId((int)$idWDT);
            if (KsefSubmissionRepository::locksDocument($submission)) throw new CustomException(self::ksefLockMessage($submission), 'errors', 409);
        }, fn(int $differenceId): ?string => $this->differences->refresh($differenceId));
    }

    /** Zamówienie, z którego trzeba wysłać sklepowi nowe ceny (null = sklep ma aktualne albo nic nie dostał). */
    public function orderWithOldShopPrices(int $wdtId): ?int
    {
        return $this->wdtProductRepository->isReceivedByShop($wdtId) ? null : $this->wdtProductRepository->orderWithOldShopPrices($wdtId);
    }

    public function isLockedForEditing(int $wdtId): bool
    {
        // Reçu par la boutique du franchisé : lignes figées (comme après KSeF).
        if ($this->wdtProductRepository->isReceivedByShop($wdtId)) return true;
        $submission = $this->ksefSubmissions->findByWdtId($wdtId);
        return KsefSubmissionRepository::locksDocument($submission);
    }

    /** Powód blokady cen dla ekranu (null = można zmieniać). */
    public function lockReason(int $wdtId): ?string
    {
        if ($this->wdtProductRepository->isReceivedByShop($wdtId)) return 'Sklep potwierdził już odbiór tej dostawy : pozycje faktury są zablokowane.';
        $submission = $this->ksefSubmissions->findByWdtId($wdtId);
        return KsefSubmissionRepository::locksDocument($submission) ? self::ksefLockMessage($submission) : null;
    }

    /** Dlaczego WDT jest zablokowana przez KSeF i co dalej (ERP nie wystawia faktur korygujących). @param array<string,mixed> $submission */
    private static function ksefLockMessage(array $submission): string
    {
        return match ($submission['status'] ?? null) {
            'accepted' => 'Ta faktura jest przyjęta w KSeF i nie można jej zmienić. Błąd poprawia faktura korygująca : ERP jej nie wystawia, zgłoś korektę księgowości.',
            'uncertain' => 'Nie wiadomo jeszcze, czy KSeF ma tę fakturę : ceny są zablokowane do wyjaśnienia (ERP sprawdza co kilka minut).',
            default => 'Ta faktura czeka na odpowiedź KSeF : ceny są zablokowane. Po odrzuceniu można je poprawić i wysłać fakturę ponownie.',
        };
    }

    public function getProductsByIdWdt($id)
    {
        return $this->wdtProductRepository->getProductsByIdWdt($id);
    }

    /** Uwaga przed ręcznym e-mailem z WDT, której prawdziwy KSeF jeszcze nie przyjął (null = nic do powiedzenia). */
    public function ksefEmailWarning(int $wdtId): ?string
    {
        $wdt = $this->getById($wdtId);
        $submission = $this->ksefSubmissions->findByWdtId($wdtId);
        if (!$wdt || !$this->awaitsKsef($wdt, $submission)) return null;
        $why = ($submission['environment'] ?? '') === 'production' && ($submission['status'] ?? '') === 'rejected' ? 'Ta faktura została odrzucona przez KSeF' : 'KSeF nie przyjął jeszcze tej faktury';
        return $why . ' : klient dostanie dokument bez numeru KSeF i kodu QR. Lepiej wysłać go po przyjęciu (Wysyłki i dokumenty › Wyślij KSeF).';
    }

    /**
     * Faktura z okresu, gdy WDT idą już do prawdziwego KSeF, której KSeF jeszcze nie przyjął. Wcześniejsze dokumenty bez zmian.
     * @param array<string,mixed> $wdt @param array<string,mixed> $submission
     */
    private function awaitsKsef(array $wdt, array $submission): bool
    {
        if (($submission['status'] ?? null) === 'accepted' && ($submission['environment'] ?? null) === 'production') return false;
        $since = $this->ksefSubmissions->productionSince();
        return $since !== null && (string) ($wdt['invoiced_date'] ?: $wdt['established_date']) >= $since;
    }

    /** @param array<string,mixed> $wdt @param array<string,mixed> $submission */
    private function ksefQrUrl(array $wdt, array $submission): ?string
    {
        if (($submission['status'] ?? null) !== 'accepted' || empty($submission['ksef_number']) || empty($submission['invoice_xml'])) return null;
        return $this->ksefQrCodes->invoiceVerificationUrl((string)($submission['environment'] ?? 'test'), (string)$wdt['consignor_nip'], (string)$wdt['invoiced_date'], (string)$submission['invoice_xml'], $submission['remote_invoice_hash'] ?? null);
    }

    /** Kod QR KSeF po prawej, nad blokiem sum (strefa zarezerwowana przez InvoiceLayout). */
    private function drawKsefQr(TCPDFService $pdf, string $url, string $label, float $top): void
    {
        $x = $pdf->getPageWidth() - 12 - 32;
        $style = ['border' => false, 'padding' => 0, 'fgcolor' => [0, 0, 0], 'bgcolor' => false];
        $pdf->write2DBarcode($url, 'QRCODE,M', $x, $top, 32, 32, $style, 'N');
        $pdf->SetFont('dejavusans', '', 6);
        $pdf->MultiCell(42, 5, $label, 0, 'C', false, 0, $x - 5, $top + 33, true);
    }
}
