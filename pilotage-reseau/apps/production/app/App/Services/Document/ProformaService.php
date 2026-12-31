<?php

namespace App\Services\Document;

use App\Core\TransactionManager;
use App\Domain\Client\Order\CustomerOrderStatus;
use App\Exceptions\CustomException;
use App\Interfaces\IDocument;
use App\Repositories\Client\ClientRepository;
use App\Repositories\Client\Order\OrderRepository;
use App\Repositories\Communication\CommunicationMessageRepository;
use App\Repositories\Company\ErpCompanyDataRepository;
use App\Repositories\Document\Proforma\ProformaProductRepository;
use App\Repositories\Document\Proforma\ProformaRepository;
use App\Repositories\Utils\OutboxRepository;
use App\Services\Utils\DocumentLabels;
use App\Services\Utils\TCPDFService;

class ProformaService implements IDocument
{
    private ProformaRepository $proformaRepository;
    private ProformaProductRepository $proformaProductRepository;
    private TransactionManager $transactionManager;
    private OrderRepository $orderRepository;
    private ErpCompanyDataRepository $erpCompanyDataRepository;
    private ClientRepository $clientRepository;

    private array $proformaStatuses = [
        "issued",
        "paid",
        "cancelled",
        // Stara proforma bez płatności (ponad 90 dni) : poza przypomnieniami i należnościami.
        "archived"
    ];

    public function __construct(
        ProformaRepository        $proformaRepository,
        ProformaProductRepository $proformaProductRepository,
        TransactionManager        $transactionManager,
        OrderRepository           $orderRepository,
        ErpCompanyDataRepository  $erpCompanyDataRepository,
        ClientRepository          $clientRepository,
        private CommunicationMessageRepository $messages,
        private OutboxRepository $outbox,
        private DifferenceRebuildService $differences
    )
    {
        $this->proformaRepository = $proformaRepository;
        $this->proformaProductRepository = $proformaProductRepository;
        $this->transactionManager = $transactionManager;
        $this->orderRepository = $orderRepository;
        $this->erpCompanyDataRepository = $erpCompanyDataRepository;
        $this->clientRepository = $clientRepository;
    }

    public function getGenerated()
    {
        return $this->proformaRepository->getGenerated();
    }

    private function getUUIDv4()
    {
        $data = random_bytes(16);
        $data[6] = chr(ord($data[6]) & 0x0f | 0x40); // wersja 4
        $data[8] = chr(ord($data[8]) & 0x3f | 0x80); // wariant
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }

    /** Adres sklepu, pod który trafia informacja o proformie. */
    private const SHOP_CALLBACK = '/webhooks/material-orders/confirmation';

    /** Kod błędu proformy → zdanie po polsku ; nigdy tekst wewnętrzny (SQL, ślad). */
    public static function reasonText(\Throwable $e): string
    {
        $known = [
            'ORDER_NOT_FOUND' => 'Nie znaleziono zamówienia. Odśwież stronę.',
            'PROFORMA_ALREADY_GENERATED' => 'To zamówienie ma już proformę. Odśwież stronę.',
            'MISSING_CLIENT_TAX_NUMBER' => 'Brak NIP / VAT klienta. Uzupełnij kartę klienta i wystaw proformę ponownie.',
            'PROFORMA_NOT_FOUND' => 'Zamówienie nie ma proformy. Odśwież stronę.',
            'PROFORMA_NOT_STALE' => 'Proforma zgadza się z zamówieniem : nowa nie jest potrzebna.',
            'PAID_PROFORMA_CANNOT_BE_REGENERATED' => 'Proforma jest opłacona, więc nie można jej zastąpić.',
            'ORDER_ALREADY_DELIVERED' => 'Sklep przyjął już tę dostawę.',
        ];
        $code = (string) strtok($e->getMessage(), ':');
        if (isset($known[$code])) return $known[$code];
        if ($e instanceof CustomException && !preg_match('/^[A-Z][A-Z0-9_]+$/D', trim($code))) return $e->getMessage();
        error_log('[proforma] ' . get_class($e) . ' ' . $e->getMessage());
        return 'Nie udało się wystawić proformy. Spróbuj ponownie ; jeśli błąd wraca, zgłoś go administracji.';
    }

    public function insertFromOrder($idOrder)
    {
        return $this->transactionManager->execute(function () use ($idOrder) {
            // Zamówienie zablokowane : podwójne kliknięcie nie wystawi dwóch proform.
            $order = $this->orderRepository->lockForShipment((int) $idOrder);
            if (!$order) {
                throw new CustomException("ORDER_NOT_FOUND", 'errors', 404);
            }
            if ((int) $order['status'] === CustomerOrderStatus::ARCHIVED && empty($order['id_wdt'])) {
                throw new CustomException('Zamówienie jest zarchiwizowane jako niewysłane : najpierw przywróć je do realizacji.', 'errors', 409);
            }
            if (!empty($order['id_proforma'])) {
                $current = $this->proformaRepository->lockById((int) $order['id_proforma']);
                if ($current && strtolower(trim((string) $current['status'])) !== 'cancelled') {
                    throw new CustomException("PROFORMA_ALREADY_GENERATED", 'errors', 409);
                }
            }

            $clientData = $this->clientRepository->getById($order['id_customer']);
            if (!$clientData || $clientData['tax_number'] === null) {
                throw new CustomException('MISSING_CLIENT_TAX_NUMBER', 'errors', 422);
            }
            $erpCompanyData = $this->erpCompanyDataRepository->first(['id' => 1]);
            $proformaNumber = $this->proformaRepository->nextNumber();

            $uuid = $this->getUUIDv4();

            $resInsert = $this->proformaRepository->insert([
                "doc_num" => $proformaNumber,
                "id_customer" => $clientData['id_customer'],
                "consignor_name" => $erpCompanyData['proforma_company_name'],
                "consignor_address_1" => $erpCompanyData['proforma_company_address_1'],
                "consignor_address_2" => $erpCompanyData['proforma_company_address_2'],
                "consignor_nip" => $erpCompanyData['proforma_company_nip'],
                "consignee_name" => $clientData['company'],
                "consignee_address_1" => $clientData['fac_street'] . " " . $clientData['fac_street_num'],
                "consignee_address_2" => $clientData['fac_zip'] . " " . $clientData['fac_town'],
                "consignee_nip" => $clientData['tax_number'],
                "consignor_bank" => $erpCompanyData['proforma_company_bank'],
                "consignor_swift" => $erpCompanyData['proforma_company_swift'],
                "established_date" => date("Y-m-d"),
                "status" => "issued",
                "uuid" => $uuid
            ]);
            if (!$resInsert) {
                throw new CustomException("PROFORMA_INSERTION_FAILED", 'errors', 500);
            }


            $proformaInsertedId = $resInsert;

            $isFreebie = !empty($order['is_freebie']);
            $resInsertProducts = $this->proformaProductRepository->insertFromOrder($proformaInsertedId, $idOrder, $isFreebie);
            if (!$resInsertProducts) {
                throw new CustomException("PROFORMA_PRODUCTS_INSERTION_FAILED", 'errors', 500);
            }

            $resUpdateOrder = $this->orderRepository->update($idOrder, ["id_proforma" => $proformaInsertedId]);
            if (!$resUpdateOrder) {
                throw new CustomException("ORDER_UPDATE_FAILED", 'errors', 500);
            }
            $this->queueShopCopy((int) $idOrder);

            return $proformaInsertedId;
        });
    }

    /**
     * Proforma zamówienia sklepu (klient z panelem franczyzy) → w kolejce do wysłania, przy każdym wystawieniu : pierwszym,
     * po zmianie zamówienia i dla domówienia, gdy sklep już je zna (supplement_order_key). Ta sama proforma tylko raz.
     */
    public function queueShopCopy(int $idOrder): bool
    {
        $order = $this->orderRepository->first(['id' => $idOrder]);
        if (!$order || empty($order['id_proforma'])) return false;
        $key = trim((string) ($order['reference'] ?? ''));
        if ($key === '' && ($order['supplement_push_status'] ?? null) === 'sent') $key = trim((string) ($order['supplement_order_key'] ?? ''));
        $client = $key === '' ? [] : $this->clientRepository->first(['id' => $order['id_customer']]);
        $credentials = json_decode((string) ($client['credentials'] ?? ''), true);
        $url = $credentials['webhooks_base_url'] ?? null;
        $secret = $credentials['secret'] ?? null;
        if (empty($client['franchisee_uid']) || !is_string($url) || !filter_var($url, FILTER_VALIDATE_URL)
            || !is_string($secret) || !preg_match('/^[0-9a-f]{64}$/iD', $secret)) return false;
        $proforma = $this->proformaRepository->first(['id' => $order['id_proforma']]);
        if (!$proforma || $proforma['uuid'] === '' || strtolower(trim((string) $proforma['status'])) === 'cancelled') return false;
        $this->outbox->queue('proforma.upload', [
            'order_key' => $key,
            'franchisee_uid' => $client['franchisee_uid'],
            'franchisee_code' => $client['franchisee_code'],
            'proforma_uuid' => $proforma['uuid'],
            's3_key' => sprintf('proformas/%s/%s/%s/%s.pdf', $client['franchisee_uid'], date('Y'), date('m'), $proforma['uuid']),
            'secret' => $secret,
            'callback_url' => rtrim($url, '/') . self::SHOP_CALLBACK,
        ], $key . '|' . $proforma['uuid']);
        return true;
    }

    /**
     * Anuluje nieopłaconą proformę (zamówienie nie zostanie wysłane, usunięte albo proforma zastąpiona) : status « cancelled »,
     * przypomnienia i wysyłka do sklepu z kolejki wycofane. Opłacona albo z zapisaną wpłatą : odmowa, nic się nie zmienia.
     * $replaced : nowa proforma przejmie wpłaty częściowe (ProformaPaidService::movePayments), więc nie blokują.
     * @return bool false, gdy nie było nic do anulowania
     */
    public function cancelUnpaid(int $id, string $why, bool $replaced = false): bool
    {
        return $this->transactionManager->execute(function () use ($id, $why, $replaced): bool {
            $proforma = $this->proformaRepository->lockById($id);
            if (!$proforma) return false;
            if (ProformaSnapshotPolicy::isPaid($proforma)) {
                throw new CustomException('Proforma ' . $proforma['doc_num'] . ' jest opłacona : najpierw rozlicz wpłatę z klientem. Jeśli to pomyłka, użyj « Cofnij « opłacona » » na liście zamówień i spróbuj ponownie.', 'errors', 409);
            }
            if (!$replaced && $this->proformaRepository->hasRecordedPayment($id)) {
                throw new CustomException('Dla proformy ' . $proforma['doc_num'] . ' zapisano wpłatę (Płatności dnia albo potwierdzenie z poczty) : najpierw rozlicz ją z klientem.', 'errors', 409);
            }
            if (strtolower(trim((string) $proforma['status'])) === 'cancelled') return false;
            if (!$this->proformaRepository->update($id, ['status' => 'cancelled'])) {
                throw new CustomException('PROFORMA_CANCELLATION_FAILED', 'errors', 500);
            }
            $this->messages->cancelQueuedProformaReminders($id, CommunicationMessageRepository::CANCEL_VOID);
            $this->outbox->cancelProforma((string) $proforma['uuid'], $why);
            return true;
        });
    }

    /** Podstawa zwolnienia z VAT drukowana na proformie (tekst bez zmian, wymagany przez klientów belgijskich). */
    public const VAT_EXEMPTION = "Exonération de TVA, article 262 ter, I du Code Général des Impôts, et autoliquidation.";

    public function renderDocument(TCPDFService $pdf, array $data): TCPDFService
    {
        $proforma = $data['proformaData'];
        $lang = $data['lang'] ?? 'fr';
        $P = fn(string $key) => DocumentLabels::pair($key, $lang);

        // Proforma = przedpłata bez VAT (zwolnienie w uwadze pod sumami) : VAT 0, razem = netto.
        // Pozycje według kategorii produktu (ProformaProductRepository::getByIdProforma) z nagłówkiem kategorii.
        $lines = [];
        foreach ((array) $data['proformaProductData'] as $item) {
            $lines[] = ['code' => $item['id_product'], 'name' => $item['product_name'], 'stat' => $item['code_stat'], 'quantity' => $item['quantity'],
                'price' => $item['price_per_carton'], 'net' => $item['total_price_net'], 'vat_rate' => 0, 'vat' => 0.0, 'gross' => $item['total_price_net'],
                'weight' => $item['total_weight_kg'], 'ppc' => $item['ppc'], 'price_piece' => $item['price_per_piece'], 'group' => (string) ($item['category_name'] ?? '')];
        }

        return InvoiceLayout::render($pdf, [
            'title_key' => 'doc_proforma',
            'number' => $proforma['doc_num'],
            'issue_date' => $proforma['established_date'],
            'delivery_date' => $data['deliveryDate'] ?? $proforma['established_date'],
            'lang' => $lang,
            'company_line' => DocumentLabels::companyLine($proforma),
            'seller' => ['name' => $proforma['consignor_name'],
                'lines' => [$proforma['consignor_address_1'], $proforma['consignor_address_2'], 'NIP: ' . DocumentLabels::taxId($proforma['consignor_nip'])]],
            'buyer' => ['name' => $proforma['consignee_name'],
                'lines' => [$proforma['consignee_address_1'], $proforma['consignee_address_2'], 'NIP/TVA: ' . DocumentLabels::taxId($proforma['consignee_nip'])]],
            'payment' => [
                [$P('payment'), $P('payment_proforma')],
                [$P('bank'), (string) $proforma['consignor_bank']],
                [$P('swift'), (string) $proforma['consignor_swift']],
                [$P('payment_reference'), (string) $proforma['doc_num']],
            ],
            'note' => self::VAT_EXEMPTION,
        ], $lines);
    }

    public function buildDocumentFromId(TCPDFService $pdf, int $id): array
    {
        $proformaData = $this->proformaRepository->first(['id' => $id]);
        if (!$proformaData) {
            throw new CustomException("PROFORMA_NOT_FOUND", 'errors', 404);
        }

        $proformaProductData = $this->proformaProductRepository->getByIdProforma($id);
        if (!$proformaProductData) {
            throw new CustomException("PROFORMA_PRODUCTS_NOT_FOUND", 'errors', 404);
        }

        $this->renderDocument($pdf, [
            'proformaData' => $proformaData,
            'proformaProductData' => $proformaProductData,
            'deliveryDate' => $this->proformaRepository->expectedShippingDate($id),
            'lang' => $this->clientRepository->communicationLang((int) $proformaData['id_customer'])]);

        $clientName = htmlspecialchars($proformaData['consignee_name']);

        $clientName = str_replace('&', '_', $clientName);
        $clientName = preg_replace('/[^A-Za-z0-9\-]/', '', $clientName);


        return ['file_string' => $pdf, 'filename' => self::filename($clientName . '_' . $proformaData['doc_num'])];
    }

    /** « PROFORMA_Klient_FP-00012_31_12_2026.pdf » : bez znaków, których nazwa pliku nie przyjmuje. */
    private static function filename(string $name): string
    {
        return 'PROFORMA_' . preg_replace('/[^\w\-]/u', '_', $name) . '.pdf';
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


    public function getWithProducts($idProforma)
    {
        $proforma = $this->proformaRepository->first(['id' => $idProforma]);
        $proforma['products'] = $this->proformaProductRepository->getByIdProforma($idProforma);

        return $proforma;
    }

    public function update($id, $data)
    {
        $proforma = $this->proformaRepository->first(['id' => $id]);
        if (!$proforma) {
            throw new CustomException("PROFORMA_NOT_FOUND", 'errors', 404);
        }
        if (ProformaSnapshotPolicy::isPaid($proforma)) {
            throw new CustomException("PAID_PROFORMA_IMMUTABLE", 'errors', 422);
        }
        if (strtolower(trim((string) ($proforma['status'] ?? ''))) === 'cancelled') {
            throw new CustomException("CANCELLED_PROFORMA_IMMUTABLE", 'errors', 422);
        }
        return $this->proformaRepository->update($id, $data);
    }

    /** Freezes the existing document snapshot. It must be used by payment integrations. */
    public function markPaid(int $id): bool
    {
        return $this->transactionManager->execute(function () use ($id) {
            $proforma = $this->proformaRepository->lockById($id);
            if (!$proforma) {
                throw new CustomException("PROFORMA_NOT_FOUND", 'errors', 404);
            }
            if (ProformaSnapshotPolicy::isPaid($proforma)) {
                // [462] Déjà payée : un rappel resté en file ne part pas non plus.
                $this->messages->cancelQueuedProformaReminders($id);
                return true;
            }
            if (strtolower(trim((string) ($proforma['status'] ?? ''))) === 'cancelled') {
                throw new CustomException("CANCELLED_PROFORMA_CANNOT_BE_PAID", 'errors', 422);
            }
            if (empty($this->proformaProductRepository->getByIdProforma($id))) {
                throw new CustomException("PROFORMA_PRODUCTS_NOT_FOUND", 'errors', 422);
            }
            $done = (bool) $this->proformaRepository->update($id, ['status' => 'paid']);
            // [462] Décision du 04.12.2026 : opłacona → les rappels de paiement encore en file ne partent pas
            // (tous les chemins : Przypomnienia, Zamówienia klientów, Płatności dnia, potwierdzenie wpłaty).
            if ($done) $this->messages->cancelQueuedProformaReminders($id);
            // Déjà expédiée : le dokument różnic réclamait toute la facture, il compte maintenant cette proforma.
            if ($done) $this->differences->afterPayment($id);
            return $done;
        });
    }

    public function getById($id)
    {
        return $this->proformaRepository->first(['id' => $id]);
    }


    public function buildDocumentFromUUID(TCPDFService $pdf, string $uuid): array
    {
        $proformaData = $this->proformaRepository->first(['uuid' => $uuid]);
        if (!$proformaData) {
            throw new CustomException("PROFORMA_NOT_FOUND", 'errors', 404);
        }

        $proformaProductData = $this->proformaProductRepository->getByIdProforma($proformaData['id']);
        if (!$proformaProductData) {
            throw new CustomException("PROFORMA_PRODUCTS_NOT_FOUND", 'errors', 404);
        }

        $this->renderDocument($pdf, [
            'proformaData' => $proformaData,
            'proformaProductData' => $proformaProductData,
            'deliveryDate' => $this->proformaRepository->expectedShippingDate((int) $proformaData['id']),
            'lang' => $this->clientRepository->communicationLang((int) $proformaData['id_customer'])]);

        return ['file_string' => $pdf, 'filename' => self::filename((string) $proformaData['doc_num'])];
    }

    public function generateDocumentPDFBytesByUuid(string $uuid): array
    {
        $pdf = new TCPDFService('P', 'mm', 'a4', true, 'UTF-8', false);

        $documentData = $this->buildDocumentFromUUID($pdf, $uuid);

        return [
            'filename' => $documentData['filename'],
            'file_string' => $documentData['file_string']->Output('', 'S')
        ];
    }

}
