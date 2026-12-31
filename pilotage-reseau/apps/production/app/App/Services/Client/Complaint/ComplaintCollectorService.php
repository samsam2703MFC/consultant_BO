<?php
namespace App\Services\Client\Complaint;

use App\Exceptions\CustomException;
use App\Repositories\Client\ClientRepository;
use App\Repositories\Client\Complaint\ComplaintAttachmentRepository;
use App\Repositories\Complaint\ComplaintDeliveryRepository;
use App\Repositories\Complaint\ComplaintRepository;
use App\Repositories\Complaint\ComplaintShopSyncRepository;
use App\Repositories\Client\Order\OrderCollectIssueRepository;
use App\Services\Client\CollectorRetryBatch;
use App\Services\Client\CollectorRunReport;
use GuzzleHttp\Psr7\CachingStream;

class ComplaintCollectorService
{
    /**
     * Le rapport du dernier « Pobierz nowe » (29.11.2026) : combien le panel en a rendu, lesquelles sont entrées dans l'ERP,
     * lesquelles y étaient déjà, lesquelles ont échoué et pourquoi, et les erreurs de récupération. Avant, le bouton disait
     * « Reklamacje zaktualizowane » quoi qu'il arrive ; des réclamations restaient « nouvelles » au panel sans jamais
     * arriver dans l'ERP, sans que personne le voie.
     */
    private const EMPTY_REPORT = ['shops' => 0, 'pulled' => 0, 'new' => [], 'known' => [], 'failed' => [], 'errors' => [], 'retry_waiting' => 0, 'retry_failed' => 0];
    private array $report = self::EMPTY_REPORT;

    /** Compteurs et codes d'erreur du passage (historique, cron_runs), et ceux de la boutique en cours. */
    private ?CollectorRunReport $run = null;
    private ?CollectorRunReport $shopRun = null;

    /** Les raisons d'échec d'un import, en clair. */
    private const IMPORT_REASONS = [
        'ORDER_NOT_FOUND' => 'zamówienie sklepu nie istnieje w ERP',
        'ORDER_NOT_LINKED_WITH_WDT' => 'zamówienie bez dokumentu WDT',
        'WDT_NOT_FOUND' => 'brak dokumentu WDT zamówienia',
        'WDT_PRODUCTS_NOT_FOUND' => 'WDT zamówienia bez produktów',
        'PRODUCT_NOT_FOUND_IN_WDT' => 'produktu nie ma na WDT zamówienia',
        'CLIENT_NOT_FOUND' => 'nieznany klient (franchisee_uid)',
        'INVALID_COMPLAINT_TYPE' => 'nieznany typ reklamacji',
        'INVALID_ROW' => 'niepełne dane ze sklepu',
        'IMPORT_FAILED' => 'zapis w ERP nieudany',
        'INSERT_COMPLAINT_ERROR' => 'zapis reklamacji nieudany',
        'INVALID_COMPLAINT_ATTACHMENT' => 'nieprawidłowy załącznik',
        'COMPLAINT_ATTACHMENT_MISMATCH' => 'załącznik należy do innej reklamacji',
        'INSERT_COMPLAINT_ATTACHMENT_ERROR' => 'zapis załącznika nieudany',
        // Réclamations de livraison (par palette) : ComplaintService::insertFromCollector.
        'COMPLAINT_SCOPE_MISMATCH' => 'reklamacja istnieje już dla innego sklepu, dostawy lub palety',
        'INVALID_DELIVERY_CLAIM' => 'niepełne dane dostawy lub palety',
        'DELIVERY_SHIPMENT_UNKNOWN' => 'dostawy ze sklepu nie ma w ERP',
        'DELIVERY_SHOP_MISMATCH' => 'dostawa należy do innego sklepu',
        'DELIVERY_DOCUMENT_MISMATCH' => 'numer dokumentu nie pasuje do dostawy',
        'DELIVERY_PALLET_UNKNOWN' => 'tej palety nie ma w dostawie',
        'DELIVERY_ORDER_MISMATCH' => 'zamówienie nie należy do tej dostawy',
        'INVALID_PALLET_WITHDRAWAL' => 'nieprawidłowe wycofanie zgłoszenia palety',
        'PALLET_WITHDRAWAL_REQUIRES_REVIEW' => 'sklep odnalazł paletę, ale reklamacja jest już rozpatrzona — sprawdź ręcznie',
        'UPDATE_COMPLAINT_ERROR' => 'zapis zmiany reklamacji nieudany',
        'DELIVERY_CLAIM_SCHEMA_NOT_READY' => 'brak migracji bazy dla reklamacji dostaw',
    ];

    public function __construct(
        private ClientRepository $clientRepository,
        private ComplaintService $complaintService,
        private ComplaintRepository $complaintRepository,
        private ComplaintAttachmentRepository $complaintAttachmentRepository,
        private ComplaintShopSyncRepository $shopSync,
        private OrderCollectIssueRepository $issues,
        private ComplaintDeliveryRepository $delivery
    )
    {
    }


    /**
     * Un passage complet (cron et bouton, même boucle). Rend les compteurs et codes d'erreur gardés dans l'historique
     * (CollectorRunReport::toArray) ; le rapport en clair pour l'écran est dans lastReport().
     */
    public function runCollector(int $limit = 50): array
    {
        $this->report = self::EMPTY_REPORT;
        $this->run = new CollectorRunReport();
        $franchiseeClients = $this->clientRepository->getFranchisee();
        if (!is_array($franchiseeClients)) {
            $this->run->error('clients', 'CLIENTS_UNAVAILABLE');
            $this->report['errors'][] = 'nie można odczytać listy sklepów';
            return $this->run->toArray();
        }
        if (!$franchiseeClients) {
            $this->report['errors'][] = 'brak klientów franczyzy z połączeniem do sklepu';
        }

        foreach ($franchiseeClients as $franchiseeClient) {
            $clientId = (int) $franchiseeClient['id'];
            $who = trim((string) ($franchiseeClient['company'] ?? '')) ?: ('klient #' . $clientId);
            $this->shopRun = new CollectorRunReport();
            $this->run->increment('clients_total');

            $missing = CollectorRunReport::configurationError($franchiseeClient);
            if ($missing !== null) {
                // Stan wysyłek : le même défaut y est déjà noté par la récupération des commandes (« config »).
                error_log(date('Y-m-d H:i:s') . '[collector] ' . $missing . ' for client id=' . $clientId);
                $this->shopRun->error('configuration', $missing);
                $this->report['errors'][] = $who . ' : ' . match ($missing) {
                    'INVALID_SECRET' => 'brak klucza sklepu',
                    'MISSING_SHOP_UID' => 'brak identyfikatora sklepu',
                    default => 'brak adresu sklepu',
                };
            } else {
                $credentials = json_decode($franchiseeClient['credentials'], true);
                $shopUid = (string) $franchiseeClient['franchisee_uid'];
                $this->report['shops']++;
                try {
                    $this->collectFromClient($shopUid, $credentials['webhooks_base_url'], $credentials['secret'], $limit, $who, $clientId);
                } catch (\Throwable $e) {
                    error_log(date('Y-m-d H:i:s') . '[collector] collect error for ' . $shopUid . ': ' . $e->getMessage());
                    $this->report['errors'][] = $who . ' : ' . $e->getMessage();
                    $this->shopRun->error('collect', 'COLLECT_EXCEPTION');
                    $this->issue('complaint_pull', $shopUid, $clientId, null, 'Pobieranie reklamacji przerwane : ' . $e->getMessage());
                }
            }
            $this->run->increment($this->shopRun->ok() ? 'clients_succeeded' : 'clients_failed');
            $this->run->merge($this->shopRun, $clientId);
        }
        return $this->run->toArray();
    }

    public function runManualCollector(int $limit = 50)
    {
        $this->runCollector($limit);
        return $this->report;
    }

    /** Le rapport en clair du dernier passage (voir $report). */
    public function lastReport(): array
    {
        return $this->report;
    }

    /** Note (ou ferme, $message null) un cas dans Stan wysyłek › Sklepy ; un journal impossible n'arrête pas l'import. */
    private function issue(string $kind, string $shopUid, ?int $clientId, ?string $key, ?string $message): void
    {
        try {
            if ($message === null) $this->issues->close([$kind], $shopUid, $key);
            else $this->issues->record($kind, $shopUid, $clientId, $key, $message);
        } catch (\Throwable $e) {
            error_log(date('Y-m-d H:i:s') . '[complaint_collector] issue not recorded: ' . $e->getMessage());
        }
    }

    /** « ORDER_NOT_FOUND » → « zamówienie sklepu nie istnieje w ERP » ; un code inconnu reste « błąd ». */
    private static function reasonText(string $code): string
    {
        return self::IMPORT_REASONS[$code] ?? 'błąd';
    }

    /** Le rapport de « Pobierz nowe », en une phrase par ligne (polonais, comme l'écran). */
    public static function reportText(array $r): string
    {
        $lines = [];
        $pulled = (int) ($r['pulled'] ?? 0);
        $lines[] = $pulled === 0
            ? 'Sklepy nie mają reklamacji do pobrania (sklepy sprawdzone : ' . (int) ($r['shops'] ?? 0) . ').'
            : 'Ze sklepów : ' . $pulled . ' reklamacji do pobrania (sklepy sprawdzone : ' . (int) ($r['shops'] ?? 0) . ').';
        if (!empty($r['new'])) {
            $lines[] = 'Nowe w ERP (' . count($r['new']) . ') : ' . implode(', ', $r['new']) . '.';
        }
        if (!empty($r['known'])) {
            $lines[] = 'Już były w ERP (' . count($r['known']) . ') : ' . implode(', ', $r['known']) . '.';
        }
        if (!empty($r['failed'])) {
            $lines[] = 'Nie zaimportowane (' . count($r['failed']) . ') :';
            foreach ($r['failed'] as $f) {
                $code = (string) ($f['reason'] ?? '');
                $lines[] = '• ' . ($f['key'] ?? '?') . ' — ' . self::reasonText($code) . ' (' . $code . ')';
            }
        }
        if (($r['retry_waiting'] ?? 0) + ($r['retry_failed'] ?? 0) > 0) {
            $lines[] = 'Ponowienia w sklepach — czekają : ' . (int) ($r['retry_waiting'] ?? 0) . ', nieudane : ' . (int) ($r['retry_failed'] ?? 0) . '.';
        }
        foreach ($r['errors'] ?? [] as $e) {
            $lines[] = 'Błąd : ' . $e;
        }
        return implode("\n", $lines);
    }

    public function collectFromClient(string $shopUid, string $baseUrl, ?string $secretHex, int $limit = 50, ?string $who = null, ?int $clientId = null): bool
    {
        if (!$baseUrl || !filter_var($baseUrl, FILTER_VALIDATE_URL)) {
            throw new CustomException("MISSING_CLIENT_CREDENTIALS", 'errors', 500);
        }
        if (!$secretHex || !preg_match('/^[0-9a-f]{64}$/i', $secretHex)) {
            throw new CustomException("MISSING_CLIENT_CREDENTIALS", 'errors', 500);
        }

        $run = $this->shopRun = new CollectorRunReport();

        // 1) BODY do PULL — retry_protocol : cet ERP sait rendre les reçus de reprise ; une boutique qui ne connaît pas ce champ l'ignore.
        $pullBody = [
            'shop_uid' => $shopUid,
            'retry_protocol' => 2,
            'batch' => max(1, min($limit, 200)),
        ];
        $raw = json_encode($pullBody, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        // 2) Podpis HMAC (secret w HEX) – podpisujemy samo body (KISS)
        $sig = hash_hmac('sha256', $raw, hex2bin($secretHex));

        // 3) PULL
        $pullUrl = rtrim($baseUrl, '/') . '/webhooks/material-suppliers/complaints/pull';
        [$code, $body, $curlErr] = $this->httpPostJson($pullUrl, $raw, [
            'X-Shop-Uid: ' . $shopUid,
            'X-Signature: ' . $sig,
        ]);

        $items = $run->readItems($code, (string) $body, $curlErr);
        if ($curlErr || $code < 200 || $code >= 300) {
            $why = ($code ? 'HTTP ' . $code . ': ' : '') . self::panelMessage((string) $body, $curlErr);
            error_log(date('Y-m-d H:i:s') . '[complaint_collector] pull failed code=' . $code . ' err=' . $curlErr . ' url=' . $pullUrl);
            $this->report['errors'][] = ($who ?? $shopUid) . ' : pobieranie nieudane — ' . $why;
            $this->issue('complaint_pull', $shopUid, $clientId, null, 'Sklep nie odpowiada na pobieranie reklamacji : ' . $why);
            return false;
        }
        // Réponse 2xx sans liste « items » (page HTML, maintenance…) : une erreur de la boutique, pas « rien à prendre ».
        $why = $items === null ? 'odpowiedź sklepu bez listy reklamacji' : null;
        try {
            $retry = $items === null ? null : new CollectorRetryBatch($body, $items, $run);
        } catch (\InvalidArgumentException) {
            $run->error('pull', 'INVALID_RETRY_RESPONSE');
            $why = 'nieprawidłowe dane ponowień ze sklepu';
        }
        if ($why !== null) {
            $this->report['errors'][] = ($who ?? $shopUid) . ' : ' . $why . ' — nic nie pobrano';
            $this->issue('complaint_pull', $shopUid, $clientId, null, 'Pobieranie reklamacji : ' . $why . ' — nic nie pobrano.');
            return false;
        }
        $this->issue('complaint_pull', $shopUid, $clientId, null, null);
        $this->report['pulled'] += count($items);
        foreach (['retry_waiting', 'retry_failed'] as $k) $this->report[$k] += $run->toArray()[$k];
        if (!$items) {
            return true; // nic do roboty
        }

        // 4) Import
        $doneKeys = [];
        // Refus : dits à la boutique seulement si elle annonce le protocole 2 (elle repropose alors la réclamation) ; sinon, comme
        // avant, une réclamation refusée n'est simplement pas confirmée.
        $failKeys = [];
        $doneReceipts = [];
        $failReceipts = [];

        foreach ($items as $itemIndex => $item) {
            $item = is_array($item) ? $item : [];
            $payload = $item['payload'] ?? null;
            $complaintUuid = $item['complaint_uuid'] ?? (is_array($payload) ? ($payload['complaint_uuid'] ?? null) : null);
            if (!$payload && is_string($item['payload_json'] ?? null)) {
                $payload = json_decode($item['payload_json'], true);
            }
            if (!is_string($complaintUuid) || $complaintUuid === '') $complaintUuid = null;
            $key = is_array($payload) && is_string($payload['complaint_key'] ?? null) ? $payload['complaint_key'] : '';

            if ($complaintUuid === null || $key === '') {
                error_log(date('Y-m-d H:i:s') . '[complaint_collector] invalid row shape');
                $shown = $key !== '' ? $key : $complaintUuid;
                $run->increment('invalid_items');
                $run->error('item', 'INVALID_ITEM', null, $itemIndex, $shown);
                $this->report['failed'][] = ['key' => $shown ?? '?', 'reason' => 'INVALID_ROW'];
                $this->issue('complaint_import', $shopUid, $clientId, $shown, 'Reklamacja ' . ($shown ?? 'bez numeru') . ' odrzucona : ' . self::reasonText('INVALID_ROW') . '.');
                if ($retry->enabled()) {
                    $failReceipts[] = $retry->receipt($itemIndex, 'INVALID_ITEM');
                    if ($complaintUuid !== null) $failKeys[] = $complaintUuid;
                }
                continue;
            }

            try {
                $complaintType = $payload['complaint_type'] ?? 'PRODUCT';
                if (!in_array($complaintType, ['PRODUCT', 'NON_PRODUCT'], true)) {
                    throw new CustomException('INVALID_COMPLAINT_TYPE', 'errors', 400);
                }

                // Już w ERP ? (insertFromCollector la reconnaît par uuid, puis par clé)
                $known = $this->complaintRepository->first(['complaint_uuid' => $complaintUuid])
                    ?: $this->complaintRepository->first(['complaint_key' => $key]);

                // 1 Import samej reklamacji
                $idComplaint = $this->complaintService->insertFromCollector([
                    'franchisee_uid' => $shopUid,
                    'complaint_type' => $complaintType,
                    'complaint_key' => $payload['complaint_key'],
                    'complaint_uuid' => $complaintUuid,
                    // Réclamation de livraison par palette (ProductionApp) : {shipment_key, pallet_id, wdt_number}, et
                    // event PALLET_FOUND quand la boutique retrouve la palette (ComplaintService::insertFromCollector).
                    'delivery' => $payload['delivery'] ?? null,
                    'event' => $payload['event'] ?? null,
                    'order_key' => $payload['order_key'] ?? null,
                    'product_sku' => $payload['supplier_sku'] ?? null,
                    'product_quantity' => $payload['product_quantity'] ?? null,
                    'reason_code' => $payload['reason_code'] ?? null,
                    'description' => $payload['description'] ?? "",
                    'requested_action' => $payload['requested_action'] ?? "",
                    'reported_at' => $payload['reported_at'] ?? null,
                    'callback_url' => "/webhooks/material-suppliers/complaints/confirmation",
                    'secret' => $secretHex
                ], $payload['attachments'] ?? []);

                if (!$idComplaint) {
                    throw new CustomException('INSERT_COMPLAINT_ERROR', 'errors', 500);
                }

                $run->increment('imported');
                $doneKeys[] = $complaintUuid;
                if ($retry->enabled()) $doneReceipts[] = $retry->receipt($itemIndex);
                $this->issue('complaint_import', $shopUid, $clientId, $key, null);
                $this->report[$known ? 'known' : 'new'][] = $key;
            } catch (\Throwable $e) {
                error_log(date('Y-m-d H:i:s') . '[complaint_collector] import failed for ' . $complaintUuid . ': ' . $e->getMessage());
                $run->increment('import_failed');
                $run->error('import', CollectorRunReport::exceptionCode($e), null, $itemIndex, $key);
                $this->report['failed'][] = ['key' => $key, 'reason' => $e->getMessage()];
                $this->issue('complaint_import', $shopUid, $clientId, $key, 'Reklamacja ' . $key . ' nie została zaimportowana : '
                    . (isset(self::IMPORT_REASONS[$e->getMessage()]) ? self::reasonText($e->getMessage()) : $e->getMessage()) . '.');
                if ($retry->enabled()) {
                    $failKeys[] = $complaintUuid;
                    $failReceipts[] = $retry->receipt($itemIndex, CollectorRunReport::receiptCode($e));
                }
                continue;
            }
        }

        // 5) ACK (DONE, puis FAIL avec le protocole 2) — nic nie psujemy, gdy się nie uda : import MUSI być idempotentny
        if ($doneKeys) $this->acknowledge($retry, 'done', $doneKeys, $doneReceipts, $shopUid, $baseUrl, $secretHex, $clientId, $who);
        if ($failReceipts) $this->acknowledge($retry, 'fail', $failKeys, $failReceipts, $shopUid, $baseUrl, $secretHex, $clientId, $who);

        return true;
    }

    /** Confirme à la boutique les réclamations prises (done) ou refusées (fail) ; une confirmation ratée est dite, rien n'est repris. */
    private function acknowledge(CollectorRetryBatch $retry, string $action, array $keys, array $receipts, string $shopUid, string $baseUrl,
                                 string $secretHex, ?int $clientId, ?string $who): void
    {
        $keys = array_values(array_unique($keys));
        $raw = json_encode($retry->attach(['complaint_uids' => $keys, 'action' => $action], $receipts), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        [$code, $reply, $err] = $this->httpPostJson(rtrim($baseUrl, '/') . '/webhooks/material-suppliers/complaints/ack', $raw, [
            'X-Shop-Uid: ' . $shopUid,
            'X-Signature: ' . hash_hmac('sha256', $raw, hex2bin($secretHex)),
        ]);
        if ($retry->acknowledge($this->shopRun, (int) $code, (string) $reply, $err, $action, count($receipts ?: $keys))) {
            $this->issue('complaint_ack', $shopUid, $clientId, $action, null);
            return;
        }
        $what = $action === 'done' ? 'przyjęcia reklamacji' : 'odrzucenia reklamacji';
        error_log(date('Y-m-d H:i:s') . '[complaint_collector] ack(' . $action . ') failed code=' . $code . ' err=' . $err);
        $this->report['errors'][] = ($who ?? $shopUid) . ' : potwierdzenie (ACK) ' . $what . ' nieudane — HTTP ' . $code . ($err ? ' ' . $err : '');
        $this->issue('complaint_ack', $shopUid, $clientId, $action, 'Sklep nie potwierdził ' . $what . ' (' . ($err ?: 'HTTP ' . $code) . ') — próba przy następnym pobraniu.');
    }

    /** Appel HTTP de la boutique (protégé : remplacé par les tests, comme dans ProductionApp). */
    protected function httpPostJson(string $url, string $rawJson, array $extraHeaders = []): array
    {
        $headers = array_merge([
            'Content-Type: application/json',
            'Accept: application/json',
        ], $extraHeaders);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_POSTFIELDS => $rawJson,
        ]);
        $body = curl_exec($ch);
        $err = curl_error($ch) ?: null;
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        return [$code, $body ?: '', $err];
    }

    public function getAttachmentPresigned($id)
    {
        $complaintAttachment = $this->complaintAttachmentRepository->first(['id' => $id]);
        if(empty($complaintAttachment)){
            return null;
        }

        $complaint = $this->complaintRepository->first(['id' => $complaintAttachment['complaint_id']]);
        if(empty($complaint)){
            return null;
        }

        $franchiseeClient = $this->clientRepository->first(['id' => $complaint['id_customer']]);
        if(empty($franchiseeClient)){
            return null;
        }
        $credentials = json_decode($franchiseeClient['credentials'] ?? '', true) ?? [];
        $secretHex = $credentials['secret'] ?? null;
        $webhookBaseUrl = $credentials['webhooks_base_url'] ?? null;


        if (!$webhookBaseUrl || !filter_var($webhookBaseUrl, FILTER_VALIDATE_URL)) {
            error_log(date('Y-m-d H:i:s') . '[complaint_presigned_url] missing or invalid webhook_base_url for client id=' . $franchiseeClient['id']);
            return null;
        }
        if (!$secretHex || !preg_match('/^[0-9a-f]{64}$/i', $secretHex)) {
            error_log(date('Y-m-d H:i:s') . '[complaint_presigned_url] missing or invalid secret for client id=' . $franchiseeClient['id']);
            return null;
        }

        $shopUid = $franchiseeClient['franchisee_uid'] ?? null;
        if (!$shopUid) {
            // bez shop_uid nie jedziemy dalej
            error_log(date('Y-m-d H:i:s') . '[complaint_presigned_url] missing shop_uid for client id=' . $franchiseeClient['id']);
            return null;
        }


        if (!$webhookBaseUrl || !filter_var($webhookBaseUrl, FILTER_VALIDATE_URL)) {
            throw new CustomException("MISSING_CLIENT_CREDENTIALS", 'errors', 500);
        }
        if (!$secretHex || !preg_match('/^[0-9a-f]{64}$/i', $secretHex)) {
            throw new CustomException("MISSING_CLIENT_CREDENTIALS", 'errors', 500);
        }

        // 1) BODY do PULL
        $pullBody = [
            'object_key' => $complaintAttachment['object_key'],
            'attachment_id' => $complaintAttachment['client_attachment_id']
        ];
        $raw = json_encode($pullBody, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        // 2) Podpis HMAC (secret w HEX) – podpisujemy samo body (KISS)
        $sig = hash_hmac('sha256', $raw, hex2bin($secretHex));

        // 3) PULL
        $pullUrl = rtrim($webhookBaseUrl, '/') . '/webhooks/material-suppliers/complaints/attachments/presigned-url';
        [$code, $body, $curlErr] = $this->httpPostJson($pullUrl, $raw, [
            'X-Shop-Uid: ' . $shopUid,
            'X-Signature: ' . $sig,
        ]);

        if ($curlErr || $code < 200 || $code >= 300) {
            error_log(date('Y-m-d H:i:s') . '[complaint_presigned_url] pull failed code=' . $code . ' err=' . $curlErr . ' url=' . $pullUrl);
            return false;
        }

        $resp = json_decode($body, true) ?: [];

        return $resp;
    }

    /**
     * La décision d'une réclamation → le panel des franchisés (webhook material-suppliers/complaints/update).
     *
     * Rend ['sent' => bool, 'skipped' => bool, 'code' => ?int, 'message' => string] et garde le résultat
     * (n_complaint_shop_sync) : un refus du panel ne passe plus inaperçu (29.11.2026 — « Reklamacja uznana » s'affichait
     * alors que le panel refusait ; CMP-3-02C3439662F45F26 restait « en vérification » au panel). skipped : client sans
     * accès boutique, rien à envoyer.
     *
     * $shopQty : la quantité acceptée dans l'unité du panel, quand elle diffère des pièces de l'ERP (une soupe
     * « 6 x 1 l » comptée 1 au panel, 6 pièces ici). Sans elle, la quantité acceptée de l'ERP part telle quelle.
     *
     * Le message est contrôlé avant l'envoi (ComplaintUpdateMessage, repris de ProductionApp) : refus = 0 accepté,
     * CREDIT = CREDIT_NOTE dans le vocabulaire du panel.
     *
     * Panne passagère (boutique injoignable, erreur 5xx, accès pas encore saisi) : réessayée toute seule (retryFailed).
     */
    public function sendComplaintUpdate($id, ?float $shopQty = null): array
    {
        return $this->sendDecision($id, $shopQty, 1);
    }

    /** $attempt : numéro de l'essai pour cette décision. */
    private function sendDecision($id, ?float $shopQty, int $attempt): array
    {
        $complaint = $this->complaintRepository->first(['id' => $id]);
        if (!$complaint) {
            throw new CustomException("COMPLAINT_NOT_FOUND", 'errors', 500);
        }
        // Une réclamation de la file durable ne part jamais en direct : la boutique recevrait deux décisions sans ordre.
        if ($this->delivery->control((int) $id)) {
            throw new \LogicException('COMPLAINT_DELIVERY_PROTOCOL_REQUIRED');
        }
        $franchiseeClient = $this->clientRepository->first(['id' => $complaint['id_customer']]);
        if (!isset($franchiseeClient) || empty($franchiseeClient)) {
            throw new CustomException("CLIENT_NOT_FOUND", 'errors', 500);
        }

        if(is_null($franchiseeClient['credentials']) || $franchiseeClient['credentials'] == ""){
            return ['sent' => false, 'skipped' => true, 'code' => null, 'message' => 'Klient bez połączenia ze sklepem.'];
        }

        $config = $this->shopConfigError($franchiseeClient);
        if ($config !== null) {
            error_log(date('Y-m-d H:i:s') . '[manual_complaint_update] ' . $config . ' for client id=' . $franchiseeClient['id']);
            return $this->shopResult((int) $id, $complaint, false, null, 'Konfiguracja klienta: ' . $config . '.', $shopQty, $attempt, true);
        }

        try {
            $message = ComplaintUpdateMessage::forShop($complaint, (string) $franchiseeClient['franchisee_uid'], $shopQty);
        } catch (\DomainException $e) {
            return $this->shopResult((int) $id, $complaint, false, null, self::invalidMessage($e), $shopQty, $attempt);
        }
        $r = $this->postDecision($franchiseeClient, $message);
        return $this->shopResult((int) $id, $complaint, $r['sent'], $r['code'], $r['message'], isset($message['accepted_qty']) ? (float) $message['accepted_qty'] : null,
            $attempt, !empty($r['retry']));
    }

    /**
     * Bin/mail_dispatch.php (toutes les 5 min) : décisions que la boutique n'a pas reçues, renvoyées avec la quantité du premier
     * envoi. La décision a changé entre-temps (autre ERP sur la même base) : cette quantité ne vaut plus rien, la ligne reste en
     * erreur dans Stan wysyłek et une personne décide.
     * @return array{sent:int, failed:int, stopped:int}
     */
    public function retryFailed(): array
    {
        $out = ['sent' => 0, 'failed' => 0, 'stopped' => 0];
        foreach ($this->shopSync->dueRetries() as $row) {
            $id = (int) $row['id_complaint'];
            try {
                $complaint = $this->complaintRepository->first(['id' => $id]);
                // Réclamation entrée depuis dans la file durable : son envoi est là, plus ici.
                if (!$complaint || $this->delivery->control($id) || $complaint['acceptance_status'] !== $row['sent_status'] || (int) $complaint['accepted_quantity'] !== (int) $row['decided_qty']) {
                    $this->shopSync->stopRetry($id);
                    $out['stopped']++;
                    continue;
                }
                $r = $this->sendDecision($id, $row['sent_qty'] === null ? null : (float) $row['sent_qty'], (int) $row['attempts'] + 1);
                if (!empty($r['skipped'])) $this->shopSync->stopRetry($id);
                $out[$r['sent'] ? 'sent' : 'failed']++;
            } catch (\Throwable $e) {
                error_log(date('Y-m-d H:i:s') . '[complaint_retry] ' . $id . ' : ' . $e->getMessage());
                $this->shopSync->stopRetry($id);
                $out['failed']++;
            }
        }
        return $out;
    }

    /** Une décision que le panel ne peut pas recevoir : ce qui ne va pas, en clair. */
    public static function invalidMessage(\DomainException $e): string
    {
        return 'Nie wysłano — ' . (['INVALID_COMPLAINT_ACCEPTED_QUANTITY' => 'ilość uznana jest niepoprawna albo większa niż zgłoszona',
            'INVALID_COMPLAINT_COMPENSATION' => 'nieznana forma rekompensaty'][$e->getMessage()] ?? 'niepełne dane decyzji (klucz, status albo data)') . '.';
    }

    /** Ce qui manque au client pour parler à sa boutique (adresse, clé, identifiant), ou null. */
    public function shopConfigError(array $client): ?string
    {
        $credentials = json_decode($client['credentials'] ?? '', true) ?? [];
        $webhookBaseUrl = $credentials['webhooks_base_url'] ?? null;
        $secretHex = $credentials['secret'] ?? null;
        if (!$webhookBaseUrl || !filter_var($webhookBaseUrl, FILTER_VALIDATE_URL)) {
            return 'brak adresu sklepu (webhooks_base_url)';
        }
        if (!$secretHex || !preg_match('/^[0-9a-f]{64}$/i', $secretHex)) {
            return 'brak klucza sklepu (secret)';
        }
        if (empty($client['franchisee_uid'])) {
            return 'brak identyfikatora sklepu (franchisee_uid)';
        }
        return null;
    }

    /** Adresse de la boutique qui reçoit les décisions. */
    public static function decisionUrl(array $credentials): string
    {
        return rtrim((string) $credentials['webhooks_base_url'], '/') . '/webhooks/material-suppliers/complaints/update';
    }

    /**
     * Une décision de la file (outbox, complaint.update ; Bin/worker_outbox.php). Part seulement si elle est encore la décision en
     * cours ; contrat 3 : la boutique doit confirmer ce numéro d'envoi. Une exception porte un code : DomainException = ne
     * passera jamais, « SUPERSEDED_COMPLAINT_UPDATE » = remplacée par une décision plus récente (rien à faire).
     */
    public function deliverQueued(int $jobId, array $payload): void
    {
        $payload = array_change_key_case($payload, CASE_LOWER);
        ComplaintUpdateMessage::validateCredentials($payload['secret'] ?? null, $payload['callback_url'] ?? null);
        $message = ComplaintUpdateMessage::fromPayload($payload);
        $durable = $message['update_contract'] === 3;

        $complaint = $this->complaintRepository->first(['complaint_key' => $message['complaint_key']]);
        $client = $complaint ? $this->clientRepository->first(['id' => $complaint['id_customer']]) : [];
        if (!$complaint || !$client) {
            throw new \RuntimeException('complaint_update_source_unavailable');
        }
        $id = (int) $complaint['id'];
        $control = $this->delivery->control($id);
        if ($durable && !$control) {
            throw new \DomainException('COMPLAINT_DELIVERY_PROTOCOL_REQUIRED');
        }
        if ($durable && $control['mode'] !== 'queued') {
            throw new \RuntimeException('complaint_delivery_paused');
        }
        $latest = $durable ? $message['delivery_sequence'] === $jobId && (int) $control['latest_job_id'] === $jobId : !$control;
        if (!$latest || ComplaintUpdateMessage::snapshot(['franchisee_uid' => (string) $client['franchisee_uid']] + $payload)
                !== ComplaintUpdateMessage::forShop($complaint, (string) $client['franchisee_uid'])) {
            throw new \DomainException('SUPERSEDED_COMPLAINT_UPDATE');
        }
        $qty = isset($message['accepted_qty']) ? (float) $message['accepted_qty'] : null;
        if ($client['franchisee_uid'] !== $message['franchisee_uid']) {
            $this->shopResult($id, $complaint, false, null, 'Zmieniono identyfikator sklepu w karcie klienta — wyślij decyzję ponownie.', $qty);
            throw new \DomainException('COMPLAINT_SHOP_CHANGED');
        }

        $body = json_encode($message, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        [$code, $reply, $err] = $this->httpPostJson($payload['callback_url'], $body, [
            'Idempotency-Key: ' . $message['complaint_key'] . '|' . $jobId,
            'X-Shop-Uid: ' . $message['franchisee_uid'],
            'X-Signature: ' . hash_hmac('sha256', $body, hex2bin($payload['secret'])),
        ]);
        $reply = str_replace($payload['secret'], '***', (string) $reply);
        $http = !$err && $code >= 200 && $code < 300;
        $accepted = $http && ($durable ? ComplaintUpdateMessage::acknowledgedDelivery($code, $reply, $message)
            : (!$this->shopSync->strictContract() || ComplaintUpdateMessage::acknowledged($code, $reply)));
        if (!$accepted) {
            $this->shopResult($id, $complaint, false, $code ?: null, $http ? 'Sklep nie potwierdził zapisu decyzji (HTTP ' . $code . ').'
                : ($code ? 'HTTP ' . $code . ': ' : '') . self::panelMessage($reply, $err), $qty);
            throw new \RuntimeException('callback_failed');
        }
        if ($durable) {
            // Décision changée pendant l'envoi : la nouvelle a son propre envoi, qui dira le résultat.
            if ($this->delivery->confirm($id, $jobId, $payload)) { $this->shopResult($id, $complaint, true, $code, '', $qty); }
            return;
        }
        $this->complaintService->markNotified($message['complaint_key']);
        $this->shopResult($id, $complaint, true, $code, '', $qty);
    }

    /**
     * Une décision → webhook material-suppliers/complaints/update du panel, signée HMAC (secret du client, en hex, sur le
     * corps). Rend ['sent' => bool, 'code' => ?int, 'message' => string] : le message du panel quand il refuse.
     */
    private function postDecision(array $client, array $message): array
    {
        $credentials = json_decode($client['credentials'] ?? '', true) ?? [];
        $secretHex = (string) ($credentials['secret'] ?? '');
        $strict = $this->shopSync->strictContract();
        // Forme d'aujourd'hui (réglage complaints.shop_strict à 0) : sans les champs du contrat 2, clé de la boutique dans le corps.
        $payload = $strict ? $message
            : array_diff_key($message, ['update_contract' => 1, 'complaint_type' => 1, 'shop_uid' => 1]) + ['secret' => $credentials['secret'] ?? ''];
        $jsonPayload = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($jsonPayload === false) {
            return ['sent' => false, 'code' => null, 'message' => 'Nie wysłano — odpowiedź zawiera znaki, których nie można przesłać.'];
        }

        // 2) Podpis HMAC (secret w HEX) – podpisujemy samo body (KISS)
        $sig = hash_hmac('sha256', $jsonPayload, hex2bin($secretHex));

        // 3) PULL
        $pullUrl = self::decisionUrl($credentials);
        [$code, $body, $curlErr] = $this->httpPostJson($pullUrl, $jsonPayload, [
            'X-Shop-Uid: ' . $client['franchisee_uid'],
            'X-Signature: ' . $sig,
        ]);
        // Une boutique qui renvoie le message reçu dans son erreur : sa clé n'entre ni au journal ni à l'écran.
        $body = str_replace($secretHex, '***', (string) $body);

        if ($curlErr || $code < 200 || $code >= 300) {
            error_log(date('Y-m-d H:i:s') . '[manual_complaint_update] pull failed code=' . $code . ' err=' . $curlErr . ' url=' . $pullUrl
                . ' body=' . mb_substr((string) $body, 0, 500));
            return ['sent' => false, 'retry' => !$code || $code >= 500 || $code === 408 || $code === 429, 'code' => $code ?: null, 'message' => ($code ? 'HTTP ' . $code . ': ' : '') . self::panelMessage((string) $body, $curlErr)];
        }
        // Contrat 2 : un 2xx ne suffit pas, la boutique dit ok et updated.
        if ($strict && !ComplaintUpdateMessage::acknowledged($code, (string) $body)) {
            error_log(date('Y-m-d H:i:s') . '[manual_complaint_update] no confirmation code=' . $code);
            return ['sent' => false, 'code' => $code, 'message' => 'Sklep nie potwierdził zapisu decyzji (HTTP ' . $code . ').'];
        }
        return ['sent' => true, 'code' => $code, 'message' => ''];
    }

    /**
     * Decyzja dla reklamacji spoza ERP (29.11.2026) : une réclamation « nouvelle » au panel que l'ERP n'a jamais reçue
     * (prise par une autre copie de l'ERP qui ne l'a pas importée, puis plus proposée) — la décision part par sa seule
     * clé, avec les accès boutique du client. Comme « Uznaj », elle passe d'abord par « en vérification ». Gardée dans
     * n_complaint_external_decision.
     *
     * @return array{key: string, sent: bool, code: ?int, message: string}
     */
    public function sendExternalDecision(int $idCustomer, string $key, string $status, string $response, bool $product,
                                        ?string $compensation = null, ?float $qty = null, ?int $userId = null): array
    {
        $key = strtoupper(trim($key));
        $fail = fn(string $m) => ['key' => $key, 'sent' => false, 'code' => null, 'message' => $m];
        if (!preg_match('/^CMP-\d+-[0-9A-F]{8,40}$/', $key)) {
            return $fail('Niepoprawny klucz reklamacji (oczekiwano CMP-…).');
        }
        if (!in_array($status, ['ACCEPTED', 'REJECTED'], true)) {
            return $fail('Decyzja : uznana albo odrzucona.');
        }
        if ($this->complaintRepository->first(['complaint_key' => $key])) {
            return $fail('Ta reklamacja jest w ERP — zdecyduj na liście reklamacji.');
        }
        $client = $this->clientRepository->first(['id' => $idCustomer]);
        if (!$client) {
            return $fail('Nieznany klient.');
        }
        $config = $this->shopConfigError($client);
        if ($config !== null) {
            return $fail('Konfiguracja klienta: ' . $config . '.');
        }
        if ($product && $status === 'ACCEPTED' && ($qty === null || $qty < 0)) {
            return $fail('Podaj ilość uznaną (w jednostkach sklepu).');
        }

        $base = ['update_contract' => 2, 'complaint_type' => $product ? 'PRODUCT' : 'NON_PRODUCT', 'complaint_key' => $key,
            'franchisee_uid' => (string) $client['franchisee_uid']];
        $productFields = fn(?string $method, $q) => $product ? ['compensation_method' => $method, 'accepted_qty' => $q] : [];

        $method = $status === 'ACCEPTED' ? (in_array($compensation, ['REPLACEMENT', 'REFUND', 'CREDIT'], true) ? $compensation : 'REPLACEMENT') : null;
        $q = $status === 'ACCEPTED' && $qty !== null ? (floor($qty) == $qty ? (int) $qty : $qty) : 0;
        try {
            $decision = ComplaintUpdateMessage::fromPayload($base + [
                'acceptance_status' => $status,
                'production_response' => $response,
                'closed_on' => $status === 'REJECTED' ? date('Y-m-d H:i:s') : null,
            ] + $productFields($method, $q));
            $inReview = ComplaintUpdateMessage::fromPayload($base + ['acceptance_status' => 'IN_REVIEW', 'production_response' => '', 'closed_on' => null]
                + $productFields(null, 0));
        } catch (\DomainException $e) {
            return $fail(self::invalidMessage($e));
        }

        // « en vérification » d'abord, comme le bouton « Uznaj » ; son échec n'arrête pas la décision.
        $review = $this->postDecision($client, $inReview);
        $r = $this->postDecision($client, $decision);

        $message = $r['message'];
        if (!$r['sent'] && !$review['sent']) {
            $message .= ' (W weryfikacji : ' . $review['message'] . ')';
        }
        $this->shopSync->recordExternal(['key' => $key, 'id_customer' => $idCustomer, 'type' => $product ? 'PRODUCT' : 'NON_PRODUCT',
            'status' => $status, 'response' => $response, 'compensation' => $product ? $method : null,
            'qty' => $product && $status === 'ACCEPTED' ? (float) $q : null, 'sent' => $r['sent'], 'code' => $r['code'],
            'message' => $message, 'id_user' => $userId]);
        // Décidée par sa clé : son import refusé n'est plus à traiter (Stan wysyłek › Sklepy).
        if ($r['sent']) $this->issue('complaint_import', (string) $client['franchisee_uid'], $idCustomer, $key, null);
        return ['key' => $key, 'sent' => $r['sent'], 'code' => $r['code'], 'message' => $message];
    }

    /** Le résultat d'un envoi, gardé sur la réclamation (n_complaint_shop_sync). */
    private function shopResult(int $id, array $complaint, bool $sent, ?int $code, string $message, ?float $qty, int $attempt = 1, bool $retry = false): array
    {
        $this->shopSync->record($id, $sent, $code, $message, $complaint['acceptance_status'] ?? null, $qty);
        $this->shopSync->plan($id, $attempt, isset($complaint['accepted_quantity']) ? (int) $complaint['accepted_quantity'] : null, !$sent && $retry);
        return ['sent' => $sent, 'skipped' => false, 'code' => $code, 'message' => $message];
    }

    /** Ce que le panel dit de son refus : le message de sa réponse JSON, sinon le début du corps. */
    public static function panelMessage(string $body, ?string $curlErr = null): string
    {
        if ($curlErr) {
            return 'brak połączenia ze sklepem (' . $curlErr . ')';
        }
        $j = json_decode($body, true);
        if (is_array($j)) {
            $parts = [];
            foreach (['message', 'error', 'detail', 'description'] as $k) {
                $v = $j[$k] ?? null;
                if (is_array($v)) {
                    $v = $v['message'] ?? json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                }
                if (is_string($v) && trim($v) !== '') {
                    $parts[] = trim($v);
                    break;
                }
            }
            if (!empty($j['errors'])) {
                $parts[] = is_string($j['errors']) ? $j['errors'] : json_encode($j['errors'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            if ($parts) {
                return mb_substr(implode(' ', $parts), 0, 400);
            }
        }
        $t = trim((string) preg_replace('/\s+/', ' ', strip_tags($body)));
        return $t !== '' ? mb_substr($t, 0, 300) : 'sklep nie podał powodu';
    }
}
