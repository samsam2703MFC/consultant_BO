<?php

namespace App\Services\Client\Complaint;


use App\Core\TransactionManager;
use App\Exceptions\CustomException;
use App\Repositories\Client\ClientRepository;
use App\Repositories\Client\Complaint\ComplaintAttachmentRepository;
use App\Repositories\Client\Order\OrderRepository;
use App\Repositories\Complaint\ComplaintRepository;
use App\Repositories\Complaint\Product\ComplaintProductPendingRepository;
use App\Repositories\Complaint\Product\ComplaintProductToSendLogRepository;
use App\Repositories\Document\DocumentRepository;
use App\Repositories\Document\Wdt\WDTProductRepository;
use App\Repositories\Document\Wdt\WDTRepository;
use App\Repositories\File\FileAttachmentRepository;
use App\Repositories\Product\FinalProductRepository;
use App\Repositories\Shipping\Complaint\ComplaintShipmentLogRepository;
use App\Repositories\Utils\OutboxRepository;
use App\Services\Client\ClientService;
use App\Services\Notification\AppNotificationService;
use App\Services\S3UrlService;
use App\Services\Utils\TCPDFService;

class ComplaintService
{
    /** Ce qu'une décision peut écrire ; closed_on et accepted_at viennent du serveur. */
    private const DECISION_FIELDS = ['acceptance_status', 'accepted_quantity', 'compensation_method', 'production_response'];
    /** Formes de compensation de l'ERP (complaint.compensation_method) ; la boutique appelle CREDIT « CREDIT_NOTE ». */
    private const COMPENSATIONS = ['REPLACEMENT', 'REFUND', 'CREDIT'];

    public function __construct(
        private ComplaintRepository                 $complaintRepository,
        private ComplaintProductPendingRepository   $complaintProductPendingRepository,
        private ComplaintProductToSendLogRepository $complaintProductToSendLogRepository,
        private ComplaintShipmentLogRepository      $complaintShipmentLogRepository,
        private TransactionManager                  $transactionManager,
        private ClientRepository                    $clientRepository,
        private OrderRepository                     $orderRepository,
        private WDTRepository                       $wdtRepository,
        private FinalProductRepository              $productRepository,
        private WDTProductRepository                $wdtProductRepository,
        private OutboxRepository                    $outboxRepository,
        private ComplaintAttachmentRepository       $complaintAttachmentRepository,
        private S3UrlService                        $s3UrlService,
        private AppNotificationService              $appNotificationService
    )
    {
    }

    public function getPendingProducts()
    {
        return $this->complaintProductPendingRepository->getAll();
    }

    public function getById($id)
    {
        return $this->complaintRepository->getById($id);
    }

    /**
     * Les clients franchisés et le préfixe de clé de leurs réclamations (CMP-3 = boutique 3 du panel) : pour choisir le client
     * d'une réclamation absente de l'ERP à partir de sa seule clé (29.11.2026).
     */
    public function franchiseClients(): array
    {
        $prefixes = [];
        foreach ($this->complaintRepository->query("SELECT id_customer, SUBSTRING_INDEX(complaint_key, '-', 2) AS p FROM complaint
                WHERE complaint_key LIKE 'CMP-%' GROUP BY id_customer, p") ?: [] as $r) {
            $prefixes[(int) $r['id_customer']][] = (string) $r['p'];
        }
        $out = [];
        foreach ($this->clientRepository->getFranchisee() ?: [] as $c) {
            $out[] = ['id' => (int) $c['id'], 'company' => (string) ($c['company'] ?? ('#' . $c['id'])), 'prefixes' => $prefixes[(int) $c['id']] ?? []];
        }
        return $out;
    }

    /** La réclamation elle-même (table complaint) : pour renvoyer sa décision au panel (29.11.2026). */
    public function findComplaint(int $id): array
    {
        return $this->complaintRepository->first(['id' => $id]) ?: [];
    }

    /** Zamiennik zaplanowany do wysłania : najwyżej tyle kartonów, ile jeszcze czeka (ostatni karton może być niepełny). */
    public function realise($id, $data)
    {
        $cartons = filter_var($data['carton_qty'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($data['shipping_date'] ?? ''));
        if ($cartons === false) throw new CustomException('Podaj liczbę kartonów (co najmniej 1).', 'errors', 422);
        if (!$date || $date->format('Y-m-d') !== $data['shipping_date']) throw new CustomException('Podaj datę wysyłki.', 'errors', 422);
        $data['carton_qty'] = $cartons;
        return $this->transactionManager->execute(function () use ($id, $data) {
            $need = $this->complaintProductPendingRepository->lockPending((int) $id);
            if (!$need || $need['pending'] <= 0) {
                throw new CustomException('Ten zamiennik jest już zaplanowany : nic więcej nie czeka. Sprawdź listę « Zwroty do wysłania ».', 'errors', 409);
            }
            $max = (int) ceil($need['pending'] / max(1, $need['ppc']));
            if ($data['carton_qty'] > $max) {
                throw new CustomException('Czeka tylko ' . $need['pending'] . ' szt., czyli najwyżej ' . $max . ' kart. Zmniejsz liczbę kartonów.', 'errors', 422);
            }

            $resInsertLog = $this->complaintProductPendingRepository->insertToSendLog([
                'carton_qty' => $data['carton_qty'],
                'shipping_date' => $data['shipping_date'],
                'id' => $id
            ]);
            if (!$resInsertLog) {
                throw new CustomException("INSERT_LOG_ERROR", 'errors', 500);
            }

            foreach ($data as $key => $value) {

                if (!in_array($key, ["carton_qty", "id"])) {
                    unset($data[$key]);
                }
            }

            $resReduce = $this->complaintProductPendingRepository->reducePendingProducts([
                'carton_qty' => $data['carton_qty'],
                'id' => $id
            ]);
            if (!$resReduce) {
                throw new CustomException("REDUCE_PENDING_PRODUCTS_ERROR", 'errors', 500);
            }

            return true;
        });
    }

    public function getPendingShipment()
    {
        return $this->complaintProductToSendLogRepository->getUnsent();
    }

    public function update($id, $data)
    {
        return $this->transactionManager->execute(function () use ($id, $data) {
            // Réclamation verrouillée (décisions concurrentes) ; palette retrouvée par la boutique : plus de décision.
            // Repris de ProductionApp : quatre champs seulement, quantité contrôlée ici aussi, et une décision répétée (double
            // clic, réponse perdue) ne remet pas les produits à envoyer — seul l'écart de quantité est ajouté.
            $before = $this->complaintRepository->lockForDecision((int) $id);
            if (!$before) {
                throw new CustomException('COMPLAINT_NOT_FOUND', 'errors', 404);
            }
            if (!empty($before['delivery_withdrawn_at'])) {
                throw new CustomException('PALLET_ALREADY_FOUND', 'errors', 409);
            }

            if (!is_array($data) || !$data || array_diff(array_keys($data), self::DECISION_FIELDS)) {
                throw new CustomException('INVALID_COMPLAINT_UPDATE', 'errors', 400);
            }
            $was = $before['acceptance_status'] ?: 'NEW';
            $product = ($before['complaint_type'] ?? 'PRODUCT') === 'PRODUCT';
            $complaint = array_replace($before, $data);
            $status = array_key_exists('acceptance_status', $data) ? $data['acceptance_status'] : $was;
            if (!in_array($status, ['NEW', 'IN_REVIEW', 'ACCEPTED', 'REJECTED'], true)
                || (isset($data['production_response']) && !is_string($data['production_response']))
                || (!$product && (array_key_exists('accepted_quantity', $data) || array_key_exists('compensation_method', $data)))) {
                throw new CustomException('INVALID_COMPLAINT_UPDATE', 'errors', 400);
            }
            if (isset($data['compensation_method']) && !in_array($data['compensation_method'], self::COMPENSATIONS, true)) {
                throw new CustomException('INVALID_COMPLAINT_COMPENSATION', 'errors', 400);
            }
            if ($status === 'REJECTED') {
                $data['closed_on'] = $was === 'REJECTED' && !empty($before['closed_on']) ? $before['closed_on'] : date('Y-m-d H:i:s');
                if ($product) $data['accepted_quantity'] = 0;
            } elseif ($product && (array_key_exists('accepted_quantity', $data) || $status === 'ACCEPTED')) {
                $qty = $complaint['accepted_quantity'] ?? null;
                if ((!is_int($qty) && !is_float($qty) && !is_string($qty)) || !is_numeric($qty) || !is_finite((float) $qty)
                    || (float) $qty < 0 || floor((float) $qty) != (float) $qty || (float) $qty > (float) $before['product_quantity']) {
                    throw new CustomException('INVALID_COMPLAINT_ACCEPTED_QUANTITY', 'errors', 400);
                }
                $data['accepted_quantity'] = (int) $qty;
            }
            $complaint = array_replace($before, $data);
            // « Zwroty do wysłania » est un total par client et produit : il ne dit pas ce qui est déjà parti, rien n'y est retiré.
            $toSend = self::replacementQuantity($complaint) - self::replacementQuantity($before);
            if ($toSend < 0) {
                throw new CustomException('REPLACEMENT_CORRECTION_REQUIRES_REVIEW', 'errors', 409);
            }
            // Date de l'acceptation : au passage à ACCEPTED seulement ; jamais inventée pour une ancienne réclamation déjà acceptée.
            if ($status === 'ACCEPTED' && $was !== 'ACCEPTED') {
                $data['accepted_at'] = date('Y-m-d H:i:s');
            }

            $res = $this->complaintRepository->update($id, $data);

            if (!$res) {
                throw new CustomException("UPDATE_COMPLAINT_ERROR", 'errors', 500);
            }

            if ($toSend > 0) {
                $resInsertProds = $this->complaintProductPendingRepository->insertProduct([
                    "id_customer" => $complaint['id_customer'],
                    "id_final_product" => $complaint['id_product'],
                    "pending_product_qty" => $toSend
                ]);
                if (!$resInsertProds) {
                    throw new CustomException("UPDATE_COMPLAINT_ERROR", 'errors', 500);
                }
            }

            return $res;
        });
    }

    /** Pièces qu'une réclamation met à envoyer : produit accepté en « Wymiana produktu », sinon 0. */
    private static function replacementQuantity(array $complaint): int
    {
        return ($complaint['complaint_type'] ?? 'PRODUCT') === 'PRODUCT'
            && ($complaint['acceptance_status'] ?? '') === 'ACCEPTED'
            && ($complaint['compensation_method'] ?? '') === 'REPLACEMENT'
                ? (int) ($complaint['accepted_quantity'] ?? 0) : 0;
    }

    public function sendComplaintUpdate($id)
    {
        $complaint = $this->complaintRepository->first(['id' => $id]);
        if (!$complaint) {
            throw new CustomException("COMPLAINT_NOT_FOUND", 'errors', 500);
        }
        $client = $this->clientRepository->first(['id' => $complaint['id_customer']]);
        if (!isset($client) || empty($client)) {
            throw new CustomException("CLIENT_NOT_FOUND", 'errors', 500);
        }
        $clientCredentials = json_decode($client['credentials'] ?? '', true);
        if(!isset($clientCredentials) || empty($clientCredentials)){
            return true;
        }

        $webhookBaseUrl = $clientCredentials['webhooks_base_url'] ?? "";
        $dedup = $complaint['complaint_key'] . "|" . uuidv4();

        try {
            return $this->outboxRepository->insert([
                'type' => 'complaint.update',
                'payload_json' => json_encode([
                    'complaint_key' => $complaint['complaint_key'],
                    'compensation_method' => $complaint['compensation_method'],
                    'acceptance_status' => $complaint['acceptance_status'],
                    'production_response' => $complaint['production_response'] ?? '',
                    'closed_on' => $complaint['closed_on'] ?? null,
                    'franchisee_uid' => $client['franchisee_uid'],
                    'secret' => $clientCredentials['secret'] ?? '',
                    'callback_url' => $webhookBaseUrl . "/webhooks/material-suppliers/complaints/update"
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'dedup_key' => $dedup
            ]);
        } catch (\Throwable $e) {
            error_log(date('Y-m-d H:i:s') . '[complaint_collector] outbox insert failed: ' . $e->getMessage());
        }

        return false;
    }

    public function updatePendingShipment($id, $data)
    {
        return $this->complaintProductToSendLogRepository->update($id, $data);
    }

    public function getUniqueShippingDate()
    {
        return $this->complaintProductPendingRepository->getUniqueShippingDate();
    }

    public function getGroupedProductReadyToPack($shippingDate)
    {
        $res_arr = [];

        $customers = $this->complaintProductPendingRepository->getUniqueClientsForSelectedShippingDate($shippingDate);


        foreach ($customers as $item) {

            $customer_data = $this->clientRepository->getById($item['id_customer']);

            $customer_name = (empty($customer_data)) ? "" : $customer_data['customer_name'];
            $customer_surname = (empty($customer_data)) ? "" : $customer_data['customer_surname'];
            $company = (empty($customer_data)) ? "" : $customer_data['company'];

            $res_arr[] = [
                "customer_data" => $customer_name . " " . $customer_surname . ", " . $company,
                "shipping_date" => date("d-m-Y", strtotime($shippingDate)),
                "product_data" => $this->complaintProductPendingRepository->getProductDataForSelectedShipingDateAndCustomer(["shipping_date" => $shippingDate, "id_customer" => $item['id_customer']])
            ];

        }

        return $res_arr;
    }

    public function getAll()
    {
        return $this->complaintShipmentLogRepository->getAll();
    }

    public function insertFromCollector(array $data, array $attachments = [])
    {
        return $this->transactionManager->execute(function () use ($data, $attachments) {

            $complaintType = $data['complaint_type'] ?? 'PRODUCT';
            if (!in_array($complaintType, ['PRODUCT', 'NON_PRODUCT'], true)) {
                throw new CustomException("INVALID_COMPLAINT_TYPE", 'errors', 400);
            }

            $exists = !empty($data['complaint_uuid'])
                ? $this->complaintRepository->first(['complaint_uuid' => $data['complaint_uuid']])
                : [];
            if (!$exists) {
                $exists = $this->complaintRepository->first(['complaint_key' => $data['complaint_key']]);
            }

            // La boutique est celle qui a été interrogée (shop_uid du pull), jamais une valeur du message.
            $client = $this->clientRepository->first(['franchisee_uid' => $data['franchisee_uid']]);
            $delivery = $data['delivery'] ?? null;
            $found = ($data['event'] ?? null) === 'PALLET_FOUND';
            $claim = ($found || $delivery !== null) ? self::deliveryClaimShape($data, $complaintType) : null;

            // Reprise d'une réclamation déjà importée : même boutique, même clé, même livraison et même palette.
            if ($exists && (!$client || (int) $exists['id_customer'] !== (int) $client['id']
                    || (string) $exists['complaint_key'] !== (string) $data['complaint_key']
                    || ($exists['delivery_shipment_key'] ?? null) !== ($claim['shipment_key'] ?? null)
                    || ($exists['delivery_pallet_id'] ?? null) !== ($claim['pallet_id'] ?? null)
                    || ($claim !== null && (string) $exists['invoice_num'] !== $claim['wdt_number']))) {
                throw new CustomException('COMPLAINT_SCOPE_MISMATCH', 'errors', 409);
            }

            if ($found) {
                return $this->withdrawPalletClaim($data, $client, $exists, $claim);
            }

            if ($exists) {
                $this->syncCollectorAttachments((int) $exists['id'], $attachments);
                return $exists['id']; // nic nie robimy ponownie
            }

            if (!isset($client) || empty($client)) {
                throw new CustomException("CLIENT_NOT_FOUND", 'errors', 500);
            }

            $existedOrder = null;
            if (!empty($data['order_key'])) {
                $existedOrder = $this->orderRepository->first([
                    'reference' => $data['order_key'],
                    'id_customer' => $client['id']
                ]);
            }

            if ($claim !== null) {
                $claim = $this->checkDeliveryClaim($claim, $client);
                $existedOrder = $this->deliveryClaimOrder($claim, $existedOrder ?: null);
                return $this->insertNonProductFromCollector($data, $client, $existedOrder, $attachments, $claim);
            }

            if ($complaintType === 'NON_PRODUCT') {
                return $this->insertNonProductFromCollector($data, $client, $existedOrder, $attachments);
            }

            if (!$existedOrder) {
                throw new CustomException("ORDER_NOT_FOUND", 'errors', 500);
            }

            if ($existedOrder['id_wdt'] == null) {
                throw new CustomException("ORDER_NOT_LINKED_WITH_WDT", 'errors', 500);
            }

            $wdt = $this->wdtRepository->first(['id' => $existedOrder['id_wdt']]);
            if (!isset($wdt) || empty($wdt)) {
                throw new CustomException("WDT_NOT_FOUND", 'errors', 500);
            }

            $wdtProducts = $this->wdtProductRepository->getGroupedByProducts($wdt['id']);
            if (!isset($wdtProducts) || empty($wdtProducts)) {
                throw new CustomException("WDT_PRODUCTS_NOT_FOUND", 'errors', 500);
            }

            $invoiceProduct = null;
            foreach ($wdtProducts as $wdtProduct) {
                if ($wdtProduct['id_product'] == $data['product_sku']) {
                    $invoiceProduct = $wdtProduct;
                    break;
                }
            }
            if (!isset($invoiceProduct) || empty($invoiceProduct)) {
                throw new CustomException("PRODUCT_NOT_FOUND_IN_WDT", 'errors', 500);
            }

            $idComplaint = $this->complaintRepository->insert([
                "complaint_uuid" => $data['complaint_uuid'] ?? null,
                "complaint_key" => $data['complaint_key'],
                "complaint_type" => 'PRODUCT',
                "complaint_reason" => $data['reason_code'],
                "requested_action" => $data['requested_action'],
                "id_customer" => $client['id'],
                "id_order" => $existedOrder['id'],
                "invoice_num" => $wdt['doc_num'],
                "id_product" => $invoiceProduct['id_product'],
                "client_comment" => $data['description'] ?? "",
                "product_quantity" => $data['product_quantity'],
                "single_purchase_price" => $invoiceProduct['price_carton'],
                "acceptance_status" => "NEW",
                "reported_at" => $data['reported_at'] ?? null
            ]);

            $this->syncCollectorAttachments((int) $idComplaint, $attachments);
            $this->notifyNewComplaint((int) $idComplaint, $data, $client, $wdt['doc_num']);

//            $webhookBaseUrl = $clientCredentials['webhooks_base_url'] ?? "";
//            $dedup = $data['complaint_key'] . "|" . $data['complaint_uuid'];
//
//            try {
//                $this->outboxRepository->insert([
//                    'type' => 'complaint.notify',
//                    'payload_json' => json_encode([
//                        'complaint_key' => $data['complaint_key'],
//                        'franchisee_uid' => $client['franchisee_uid'],
//                        'secret' => $data['secret'] ?? '',
//                        'callback_url' => $webhookBaseUrl . $data['callback_url']
//                    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
//                    'dedup_key' => $dedup
//                ]);
//            } catch (\Throwable $e) {
//                error_log('[complaint_collector] outbox insert failed: ' . $e->getMessage());
//            }

            return $idComplaint;
        });
    }

    private function insertNonProductFromCollector(array $data, array $client, ?array $order, array $attachments, ?array $claim = null, bool $notify = true): int
    {
        $row = [
            'complaint_uuid' => $data['complaint_uuid'] ?? null,
            'complaint_key' => $data['complaint_key'],
            'complaint_type' => 'NON_PRODUCT',
            'complaint_reason' => $data['reason_code'] ?? null,
            'requested_action' => null,
            'id_customer' => $client['id'],
            'id_order' => $order['id'] ?? null,
            'invoice_num' => $claim['wdt_number'] ?? null,
            'id_product' => null,
            'client_comment' => $data['description'] ?? '',
            'product_quantity' => null,
            'single_purchase_price' => null,
            'acceptance_status' => 'NEW',
            'reported_at' => $data['reported_at'] ?? null
        ];
        if ($claim !== null) {
            // Colonnes de la migration 282 : seulement pour une réclamation de livraison (les autres n'en dépendent pas).
            $row['delivery_shipment_key'] = $claim['shipment_key'];
            $row['delivery_pallet_id'] = $claim['pallet_id'];
        }
        $idComplaint = $this->complaintRepository->insert($row);

        if (!$idComplaint) {
            throw new CustomException("INSERT_COMPLAINT_ERROR", 'errors', 500);
        }
        if ($claim !== null) {
            // Base sans la migration 282 en mode non strict : un code tronqué ou une clé perdue annule l'import.
            $saved = $this->complaintRepository->first(['id' => $idComplaint]);
            if (($saved['complaint_reason'] ?? null) !== $data['reason_code'] || ($saved['delivery_shipment_key'] ?? null) !== $claim['shipment_key']
                || ($saved['delivery_pallet_id'] ?? null) !== $claim['pallet_id']) {
                throw new CustomException('DELIVERY_CLAIM_SCHEMA_NOT_READY', 'errors', 500);
            }
        }

        $this->syncCollectorAttachments((int) $idComplaint, $attachments);
        if ($notify) {
            $this->notifyNewComplaint((int) $idComplaint, $data, $client, $claim['wdt_number'] ?? null);
        }

        return (int) $idComplaint;
    }

    /**
     * Forme d'une réclamation de livraison (contrat de ProductionApp) : NON_PRODUCT, delivery = {shipment_key (texte de
     * chiffres), pallet_id (numéro de palette ou « loose »), wdt_number (numéro du document)}, code de motif texte.
     * @return array{shipment_key:string, pallet_id:string, wdt_number:string}
     */
    public static function deliveryClaimShape(array $data, string $complaintType): array
    {
        $d = $data['delivery'] ?? null;
        if (!is_array($d) || $complaintType !== 'NON_PRODUCT'
            || !is_string($d['shipment_key'] ?? null) || !preg_match('/^[1-9][0-9]{0,63}$/D', $d['shipment_key'])
            || !is_string($d['pallet_id'] ?? null) || !preg_match(ComplaintRepository::DELIVERY_PALLET_PATTERN, $d['pallet_id'])
            || !is_string($d['wdt_number'] ?? null) || trim($d['wdt_number']) === '' || mb_strlen($d['wdt_number']) > 255
            || !is_string($data['complaint_key'] ?? null) || trim($data['complaint_key']) === ''
            || !is_string($data['reason_code'] ?? null) || !preg_match('/^[A-Za-z0-9_]{1,64}$/D', $data['reason_code'])) {
            throw new CustomException('INVALID_DELIVERY_CLAIM', 'errors', 422);
        }
        return ['shipment_key' => $d['shipment_key'], 'pallet_id' => $d['pallet_id'], 'wdt_number' => trim($d['wdt_number'])];
    }

    /**
     * Nouvelle réclamation de livraison contrôlée dans nos données : livraison connue (franchise_shipment), de cette
     * boutique (shop_uid et client de la commande tête), même numéro de document, palette présente sur une ligne du WDT
     * (« loose » seulement pour une livraison sur facture). Le numéro gardé est celui de notre document.
     */
    private function checkDeliveryClaim(array $claim, array $client): array
    {
        $shipment = $this->complaintRepository->deliveryShipment($claim['shipment_key']);
        if (!$shipment) {
            throw new CustomException('DELIVERY_SHIPMENT_UNKNOWN', 'errors', 422);
        }
        if ((string) $shipment['shop_uid'] !== (string) $client['franchisee_uid'] || (int) $shipment['lead_customer'] !== (int) $client['id']) {
            throw new CustomException('DELIVERY_SHOP_MISMATCH', 'errors', 409);
        }
        $document = $shipment['id_wdt'] !== null ? $shipment['wdt_doc_num'] : $shipment['invoice_doc_num'];
        if ($document === null || trim((string) $document) !== $claim['wdt_number']) {
            throw new CustomException('DELIVERY_DOCUMENT_MISMATCH', 'errors', 409);
        }
        $onDocument = $shipment['id_wdt'] !== null
            ? $claim['pallet_id'] !== 'loose' && $this->complaintRepository->palletOnWdt((int) $shipment['id_wdt'], $claim['pallet_id'])
            : $claim['pallet_id'] === 'loose';
        if (!$onDocument) {
            throw new CustomException('DELIVERY_PALLET_UNKNOWN', 'errors', 422);
        }
        return $claim + ['id_lead_order' => (int) $shipment['id_lead_order']];
    }

    /** Commande de la réclamation : celle de order_key si elle est de cette livraison, sinon la commande tête. */
    private function deliveryClaimOrder(array $claim, ?array $order): array
    {
        if ($order !== null) {
            if ($this->complaintRepository->orderShipmentKey((int) $order['id']) !== $claim['shipment_key']) {
                throw new CustomException('DELIVERY_ORDER_MISMATCH', 'errors', 409);
            }
            return $order;
        }
        return ['id' => $claim['id_lead_order']];
    }

    /**
     * Palette retrouvée par la boutique (event PALLET_FOUND, motif MISSING_PALLET) : la réclamation est fermée
     * (REJECTED, closed_on, delivery_withdrawn_at, mention dans le commentaire), jamais supprimée. Le message peut
     * précéder la réclamation d'origine : une réclamation déjà fermée est alors créée, la suivante n'est pas rouverte.
     * Une réclamation déjà décidée chez nous n'est pas fermée : PALLET_WITHDRAWAL_REQUIRES_REVIEW (à voir à la main).
     */
    private function withdrawPalletClaim(array $data, array $client, array $exists, array $claim): int
    {
        if (!$client || ($data['reason_code'] ?? '') !== 'MISSING_PALLET') {
            throw new CustomException('INVALID_PALLET_WITHDRAWAL', 'errors', 422);
        }
        if ($exists) {
            $id = (int) $exists['id'];
        } else {
            $checked = $this->checkDeliveryClaim($claim, $client);
            $order = null;
            if (!empty($data['order_key'])) {
                $order = $this->orderRepository->first(['reference' => $data['order_key'], 'id_customer' => $client['id']]) ?: null;
            }
            $id = $this->insertNonProductFromCollector($data, $client, $this->deliveryClaimOrder($checked, $order), [], $checked, false);
        }
        $row = $this->complaintRepository->lockForDecision($id);
        if (!$row || (int) $row['id_customer'] !== (int) $client['id'] || $row['complaint_reason'] !== 'MISSING_PALLET'
            || (string) $row['complaint_key'] !== (string) $data['complaint_key']) {
            throw new CustomException('INVALID_PALLET_WITHDRAWAL', 'errors', 409);
        }
        if (!empty($row['delivery_withdrawn_at'])) {
            return $id;
        }
        if (!in_array($row['acceptance_status'] ?: 'NEW', ['NEW', 'IN_REVIEW'], true)) {
            throw new CustomException('PALLET_WITHDRAWAL_REQUIRES_REVIEW', 'errors', 409);
        }
        $now = date('Y-m-d H:i:s');
        if (!$this->complaintRepository->update($id, [
            'acceptance_status' => 'REJECTED', 'closed_on' => $now, 'delivery_withdrawn_at' => $now,
            'client_comment' => "Wycofano zgłoszenie – sklep odnalazł paletę.\n" . ($row['client_comment'] ?? ''),
        ])) {
            throw new CustomException('UPDATE_COMPLAINT_ERROR', 'errors', 500);
        }
        return $id;
    }

    /** Nowa reklamacja od franczyzobiorcy : powiadomienie w dzwonku (raz na reklamację). */
    private function notifyNewComplaint(int $idComplaint, array $data, array $client, ?string $invoiceNum): void
    {
        $who = $client['company'] ?? ('klienta #' . $client['id']);
        $this->appNotificationService->publish(
            'new_complaint',
            'warning',
            'Wpłynęła nowa reklamacja',
            'Reklamacja od ' . $who . ($invoiceNum ? ' (faktura ' . $invoiceNum . ')' : '') . '.',
            '/franchise-complaints',
            ['id_complaint' => $idComplaint, 'complaint_key' => $data['complaint_key'] ?? null],
            'new_complaint:' . ($data['complaint_uuid'] ?? $data['complaint_key'] ?? $idComplaint)
        );
    }

    private function syncCollectorAttachments(int $complaintId, array $attachments): void
    {
        foreach ($attachments as $attachment) {
            $clientAttachmentId = $attachment['id'] ?? null;
            $objectKey = $attachment['object_key'] ?? null;
            if ($clientAttachmentId === null || !is_string($objectKey) || $objectKey === '') {
                throw new CustomException('INVALID_COMPLAINT_ATTACHMENT', 'errors', 400);
            }

            $existing = $this->complaintAttachmentRepository->first([
                'complaint_id' => $complaintId,
                'client_attachment_id' => $clientAttachmentId,
            ]);
            if ($existing) {
                if (($existing['object_key'] ?? null) !== $objectKey) {
                    throw new CustomException('COMPLAINT_ATTACHMENT_MISMATCH', 'errors', 409);
                }
                continue;
            }

            $inserted = $this->complaintAttachmentRepository->insert([
                'complaint_id' => $complaintId,
                'client_attachment_id' => $clientAttachmentId,
                'object_key' => $objectKey,
            ]);
            if (!$inserted) {
                throw new CustomException('INSERT_COMPLAINT_ATTACHMENT_ERROR', 'errors', 500);
            }
        }
    }

    public function getNextShippingDates(): array
    {
        return $this->complaintRepository->getNextShippingDates();
    }

    /**
     * [243] Reklamacje › Wykres (makieta 16) : wszystkie reklamacje na osi czasu — wiersz = grupa produkcji, dzień
     * zgłoszenia, wartość (kartony rozpoczęte = szt. ÷ szt./kart. w górę, × cena kartonu z WDT), decyzja (przyjęta /
     * odrzucona / otwarta). Wartość przyjęta = kartony rozpoczęte z ilości przyjętej × cena kartonu (jak raport miesięczny).
     */
    public function chart(): array
    {
        $groups = array_map(fn($g) => ['id' => (int) $g['id'], 'name' => (string) $g['name_pl']], $this->complaintRepository->chartGroups());
        $known = array_flip(array_column($groups, 'id'));
        $out = [];
        foreach ($this->complaintRepository->chartRows() as $r) {
            // [362] Ilość w sztukach → kartony rozpoczęte (szt. ÷ szt./kart., w górę) × cena kartonu — wcześniej sztuki × cena KARTONU.
            $price = (float) ($r['single_purchase_price'] ?? 0);
            $ppc = (float) ($r['ppc'] ?? 1);
            $qty = (float) ($r['product_quantity'] ?? 0);
            $status = (string) $r['status'];
            $nonProduct = ($r['complaint_type'] ?? 'PRODUCT') === 'NON_PRODUCT';
            $gid = $r['group_id'] !== null && isset($known[(int) $r['group_id']]) ? (int) $r['group_id'] : null;
            $out[] = [
                'id' => (int) $r['id'],
                'day' => (string) $r['day'],
                'state' => $status === 'ACCEPTED' ? 'acc' : ($status === 'REJECTED' ? 'rej' : 'open'),
                'status' => $status,
                'row' => $nonProduct ? 'other' : ($gid !== null ? 'g' . $gid : 'none'),
                'product' => $nonProduct ? 'Reklamacja bez produktu' : (string) ($r['product'] ?? '—'),
                'customer_id' => $r['id_customer'] !== null ? (int) $r['id_customer'] : null,
                'customer' => (string) ($r['customer'] ?? '—'),
                'qty' => round($qty, 2),
                'value' => ComplaintRepository::value($qty, $ppc, $price),
                'accepted_value' => $status === 'ACCEPTED' ? ComplaintRepository::value((float) ($r['accepted_quantity'] ?? 0), $ppc, $price) : null,
                'reason' => \App\Core\Helpers\ComplaintReasonTranslator::translate($r['complaint_reason'] ?? null),
                // Czas decyzji (dni od zgłoszenia do decyzji, jak raport miesięczny) ; ujemny = dane niespójne → pominięty.
                'decision_days' => $r['decision_days'] !== null && (float) $r['decision_days'] >= 0 ? round((float) $r['decision_days'], 1) : null,
            ];
        }
        return ['complaints' => $out, 'groups' => $groups, 'today' => date('Y-m-d')];
    }

    /**
     * [363] Fenêtre de détail (Reklamacje › Wykres) : la réclamation d'origine (raison, commentaire du magasin, pièces,
     * compensation demandée), ses photos, ce qui a été envoyé (ligne WDT : cartons, pièces par carton, prix du carton)
     * et le calcul de la valeur (cartons entamés × prix du carton), la décision et la réponse envoyée au magasin.
     */
    public function detail(int $id): ?array
    {
        $r = $this->complaintRepository->detailRow($id);
        if ($r === null) return null;
        $labels = ['REFUND' => 'Zwrot pieniędzy', 'REPLACEMENT' => 'Wymiana produktu', 'CREDIT' => 'Kredyt na konto'];
        $status = ['NEW' => 'Nowa', 'IN_REVIEW' => 'W weryfikacji', 'ACCEPTED' => 'Przyjęta', 'REJECTED' => 'Odrzucona'];
        $ppc = max(1.0, (float) ($r['ppc'] ?? 1));
        $price = (float) ($r['single_purchase_price'] ?? 0);
        $qty = (float) ($r['product_quantity'] ?? 0);
        $acc = $r['accepted_quantity'] !== null ? (float) $r['accepted_quantity'] : null;
        $shipped = [];
        if ($r['wdt_id'] !== null && $r['id_product'] !== null) {
            foreach ($this->complaintRepository->shippedLines((int) $r['wdt_id'], (int) $r['id_product']) as $l) {
                $lppc = (float) ($l['ppc'] ?? 0);
                $shipped[] = ['cartons' => (float) $l['quantity'], 'ppc' => $lppc ?: null, 'pieces' => $lppc ? round((float) $l['quantity'] * $lppc, 2) : null,
                    'price_carton' => (float) $l['price_carton'], 'total' => (float) $l['total_net']];
            }
        }
        $attachments = array_map(fn($a) => ['id' => (int) $a['id'], 'name' => basename((string) ($a['object_key'] ?? '')),
            'image' => (bool) preg_match('/\.(jpe?g|png|webp|gif|heic|heif)$/i', (string) ($a['object_key'] ?? ''))],
            $this->complaintAttachmentRepository->getByComplaint($id) ?: []);
        return [
            'id' => (int) $r['id'],
            'non_product' => ($r['complaint_type'] ?? 'PRODUCT') === 'NON_PRODUCT',
            'reported_at' => $r['reported_at'], 'decided_at' => $r['decided_at'],
            'status' => $r['status'], 'status_label' => $status[$r['status']] ?? $r['status'],
            'customer' => $r['customer'], 'product' => $r['product'],
            'invoice_num' => $r['invoice_num'], 'invoice_date' => $r['invoice_date'],
            'reason' => \App\Core\Helpers\ComplaintReasonTranslator::translate($r['complaint_reason'] ?? null),
            'client_comment' => (string) ($r['client_comment'] ?? ''),
            'requested_action' => $r['requested_action'] ? ($labels[$r['requested_action']] ?? $r['requested_action']) : null,
            'compensation' => $r['compensation_method'] ? ($labels[$r['compensation_method']] ?? $r['compensation_method']) : null,
            'production_response' => (string) ($r['production_response'] ?? ''),
            'seen' => $r['seen_label'] ?? null, // [367] grupa produkcji widziała (tablet) : data · grupa · osoba
            'quantity' => $qty, 'accepted_quantity' => $acc, 'ppc' => $ppc, 'carton_price' => $price,
            'cartons' => $qty > 0 ? (int) ceil($qty / $ppc - 0.000001) : 0,
            'accepted_cartons' => $acc !== null && $acc > 0 ? (int) ceil($acc / $ppc - 0.000001) : null,
            'value' => ComplaintRepository::value($qty, $ppc, $price),
            'accepted_value' => $acc !== null ? ComplaintRepository::value($acc, $ppc, $price) : null,
            'attachments' => $attachments,
            'shipped' => $shipped,
            // Réclamation de livraison (migration 282) : livraison, palette, palette retrouvée par la boutique.
            'delivery' => !empty($r['delivery_shipment_key']) ? ['shipment_key' => (string) $r['delivery_shipment_key'],
                'pallet_id' => (string) $r['delivery_pallet_id'], 'withdrawn_at' => $r['delivery_withdrawn_at']] : null,
        ];
    }

    /**
     * [391] Fenêtre de détail sans montants (profils autres que Finanse et CEO, règle [312], décision du 23.11.2026) :
     * on garde pièces et cartons, on retire prix du carton, valeurs et totaux des lignes envoyées.
     */
    public static function withoutAmounts(array $d): array
    {
        $d['carton_price'] = null;
        $d['value'] = null;
        $d['accepted_value'] = null;
        $d['shipped'] = array_map(fn($l) => ['price_carton' => null, 'total' => null] + $l, $d['shipped'] ?? []);
        $d['values'] = false;
        return $d;
    }

    public function getComplaints()
    {
        $res = $this->complaintRepository->getAll();
        if (!$res) return [];

        foreach ($res as &$item) {
            $item['attachments'] = $this->complaintAttachmentRepository->getByComplaint($item['id']);
        }

        return $res;
    }

    public function markNotified($complaintKey)
    {
        return $this->complaintRepository->update($complaintKey, ["notified_at" => date("Y-m-d H:i:s")], "complaint_key");
    }

}
