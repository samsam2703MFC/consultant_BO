<?php
namespace App\Services\Client\Complaint;

use App\Exceptions\CustomException;
use App\Repositories\Client\ClientRepository;
use App\Repositories\Client\Complaint\ComplaintAttachmentRepository;
use App\Repositories\Complaint\ComplaintRepository;
use App\Repositories\Complaint\ComplaintShopSyncRepository;
use GuzzleHttp\Psr7\CachingStream;

class ComplaintCollectorService
{
    /**
     * Le rapport du dernier « Pobierz nowe » (29.11.2026) : combien le panel en a rendu, lesquelles sont entrées dans l'ERP,
     * lesquelles y étaient déjà, lesquelles ont échoué et pourquoi, et les erreurs de récupération. Avant, le bouton disait
     * « Reklamacje zaktualizowane » quoi qu'il arrive ; des réclamations restaient « nouvelles » au panel sans jamais
     * arriver dans l'ERP, sans que personne le voie.
     */
    private array $report = [];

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
    ];

    public function __construct(
        private ClientRepository $clientRepository,
        private ComplaintService $complaintService,
        private ComplaintRepository $complaintRepository,
        private ComplaintAttachmentRepository $complaintAttachmentRepository,
        private ComplaintShopSyncRepository $shopSync
    )
    {
    }


    public function runCollector(int $limit = 50)
    {
        $franchiseeClients = $this->clientRepository->getFranchisee();
        if (empty($franchiseeClients)) {
            return;
        }

        foreach ($franchiseeClients as $franchiseeClient) {
            $credentials = json_decode($franchiseeClient['credentials'] ?? '', true) ?? [];
            $secretHex = $credentials['secret'] ?? null;
            $webhookBaseUrl = $credentials['webhooks_base_url'] ?? null;

            if (!$webhookBaseUrl || !filter_var($webhookBaseUrl, FILTER_VALIDATE_URL)) {
                error_log(date('Y-m-d H:i:s') . '[collector] missing or invalid webhook_base_url for client id=' . $franchiseeClient['id']);
                continue;
            }
            if (!$secretHex || !preg_match('/^[0-9a-f]{64}$/i', $secretHex)) {
                error_log(date('Y-m-d H:i:s') . '[collector] missing or invalid secret for client id=' . $franchiseeClient['id']);
                continue;
            }

            // Skąd shopUid? Najlepiej z kolumny klienta:
            $shopUid = $franchiseeClient['franchisee_uid'] ?? null;

            if (!$shopUid) {
                // bez shop_uid nie jedziemy dalej
                error_log(date('Y-m-d H:i:s') . '[collector] missing shop_uid for client id=' . $franchiseeClient['id']);
                continue;
            }

            try {
                $this->collectFromClient($shopUid, $webhookBaseUrl, $secretHex, $limit);
            } catch (\Throwable $e) {
                error_log(date('Y-m-d H:i:s') . '[collector] collect error for ' . $shopUid . ': ' . $e->getMessage());
            }
        }
    }

    public function runManualCollector(int $limit = 50)
    {
        $this->report = ['shops' => 0, 'pulled' => 0, 'new' => [], 'known' => [], 'failed' => [], 'errors' => []];
        $franchiseeClients = $this->clientRepository->getFranchisee();

        if (empty($franchiseeClients)) {
            $this->report['errors'][] = 'brak klientów franczyzy z połączeniem do sklepu';
            return $this->report;
        }

        foreach ($franchiseeClients as $franchiseeClient) {
            $credentials = json_decode($franchiseeClient['credentials'] ?? '', true) ?? [];
            $secretHex = $credentials['secret'] ?? null;
            $webhookBaseUrl = $credentials['webhooks_base_url'] ?? null;
            $who = trim((string) ($franchiseeClient['company'] ?? '')) ?: ('klient #' . $franchiseeClient['id']);


            if (!$webhookBaseUrl || !filter_var($webhookBaseUrl, FILTER_VALIDATE_URL)) {
                error_log(date('Y-m-d H:i:s') . '[collector] missing or invalid webhook_base_url for client id=' . $franchiseeClient['id']);
                $this->report['errors'][] = $who . ' : brak adresu sklepu';
                continue;
            }
            if (!$secretHex || !preg_match('/^[0-9a-f]{64}$/i', $secretHex)) {
                error_log(date('Y-m-d H:i:s') . '[collector] missing or invalid secret for client id=' . $franchiseeClient['id']);
                $this->report['errors'][] = $who . ' : brak klucza sklepu';
                continue;
            }

            // Skąd shopUid? Najlepiej z kolumny klienta:
            $shopUid = $franchiseeClient['franchisee_uid'] ?? null;

            if (!$shopUid) {
                // bez shop_uid nie jedziemy dalej
                error_log(date('Y-m-d H:i:s') . '[collector] missing shop_uid for client id=' . $franchiseeClient['id']);
                $this->report['errors'][] = $who . ' : brak identyfikatora sklepu';
                continue;
            }

            $this->report['shops']++;
            try {
                $this->collectFromClient($shopUid, $webhookBaseUrl, $secretHex, $limit, $who);
            } catch (\Throwable $e) {
                error_log(date('Y-m-d H:i:s') . '[collector] collect error for ' . $shopUid . ': ' . $e->getMessage());
                $this->report['errors'][] = $who . ' : ' . $e->getMessage();
            }
        }

        return $this->report;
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
                $lines[] = '• ' . ($f['key'] ?? '?') . ' — ' . (self::IMPORT_REASONS[$code] ?? 'błąd') . ' (' . $code . ')';
            }
        }
        foreach ($r['errors'] ?? [] as $e) {
            $lines[] = 'Błąd : ' . $e;
        }
        return implode("\n", $lines);
    }

    public function collectFromClient(string $shopUid, string $baseUrl, ?string $secretHex, int $limit = 50, ?string $who = null): bool
    {
        if (!$baseUrl || !filter_var($baseUrl, FILTER_VALIDATE_URL)) {
            throw new CustomException("MISSING_CLIENT_CREDENTIALS", 'errors', 500);
        }
        if (!$secretHex || !preg_match('/^[0-9a-f]{64}$/i', $secretHex)) {
            throw new CustomException("MISSING_CLIENT_CREDENTIALS", 'errors', 500);
        }

        // 1) BODY do PULL
        $pullBody = [
            'shop_uid' => $shopUid,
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

        if ($curlErr || $code < 200 || $code >= 300) {
            error_log(date('Y-m-d H:i:s') . '[complaint_collector] pull failed code=' . $code . ' err=' . $curlErr . ' url=' . $pullUrl);
            $this->report['errors'][] = ($who ?? $shopUid) . ' : pobieranie nieudane — ' . ($code ? 'HTTP ' . $code . ': ' : '') . self::panelMessage((string) $body, $curlErr);
            return false;
        }

        $resp = json_decode($body, true) ?: [];
        $items = $resp['items'] ?? [];
        $this->report['pulled'] = ($this->report['pulled'] ?? 0) + (is_array($items) ? count($items) : 0);
        if (!$items) {
            return true; // nic do roboty
        }

        // 4) Import
        $doneKeys = [];

        foreach ($items as $item) {
            $complaintUuid = $item['complaint_uuid'] ?? ($item['payload']['complaint_uuid'] ?? null);
            $payload = $item['payload'] ?? null;
            if (!$payload && isset($item['payload_json'])) {
                $payload = json_decode($item['payload_json'], true);
            }

            if (!$complaintUuid || !is_array($payload)) {
                error_log(date('Y-m-d H:i:s') . '[complaint_collector] invalid row shape');
                $this->report['failed'][] = ['key' => (string) ($payload['complaint_key'] ?? $complaintUuid ?? '?'), 'reason' => 'INVALID_ROW'];
                continue;
            }
            $key = (string) ($payload['complaint_key'] ?? $complaintUuid);

            try {
                $complaintType = $payload['complaint_type'] ?? 'PRODUCT';
                if (!in_array($complaintType, ['PRODUCT', 'NON_PRODUCT'], true)) {
                    throw new CustomException('INVALID_COMPLAINT_TYPE', 'errors', 400);
                }

                // Już w ERP ? (insertFromCollector la reconnaît par uuid, puis par clé)
                $known = $this->complaintRepository->first(['complaint_uuid' => $complaintUuid])
                    ?: ($key !== '' ? $this->complaintRepository->first(['complaint_key' => $key]) : []);

                // 1 Import samej reklamacji
                $this->complaintService->insertFromCollector([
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

                $doneKeys[] = $complaintUuid;
                $this->report[$known ? 'known' : 'new'][] = $key;
            } catch (\Throwable $e) {
                error_log(date('Y-m-d H:i:s') . '[complaint_collector] import failed for ' . $complaintUuid . ': ' . $e->getMessage());
                $this->report['failed'][] = ['key' => $key, 'reason' => $e->getMessage()];
                continue;
            }
        }

        // 5) ACK (DONE)
        if ($doneKeys) {
            $ackBody = [
                'complaint_uids' => array_values(array_unique($doneKeys)),
                'action' => 'done',
            ];
            $ackRaw = json_encode($ackBody, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $ackSig = hash_hmac('sha256', $ackRaw, hex2bin($secretHex));
            $ackUrl = rtrim($baseUrl, '/') . '/webhooks/material-suppliers/complaints/ack';

            [$ackCode, , $ackErr] = $this->httpPostJson($ackUrl, $ackRaw, [
                'X-Shop-Uid: ' . $shopUid,
                'X-Signature: ' . $ackSig,
            ]);

            if ($ackErr || $ackCode < 200 || $ackCode >= 300) {
                // nic nie psujemy – import MUSI być idempotentny
                error_log(date('Y-m-d H:i:s') . '[complaint_collector] ack(done) failed code=' . $ackCode . ' err=' . $ackErr);
                $this->report['errors'][] = ($who ?? $shopUid) . ' : potwierdzenie (ACK) nieudane — HTTP ' . $ackCode . ($ackErr ? ' ' . $ackErr : '');
            }
        }

        return true;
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
     */
    public function sendComplaintUpdate($id, ?float $shopQty = null): array
    {
        $complaint = $this->complaintRepository->first(['id' => $id]);
        if (!$complaint) {
            throw new CustomException("COMPLAINT_NOT_FOUND", 'errors', 500);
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
            return $this->shopResult((int) $id, $complaint, false, null, 'Konfiguracja klienta: ' . $config . '.', null);
        }

        $row = $complaint;
        if (($complaint['complaint_type'] ?? 'PRODUCT') === 'PRODUCT') {
            // Quantité dans l'unité du panel ; une réclamation « en vérification » n'en a pas encore : 0.
            $row['accepted_quantity'] = $shopQty ?? $complaint['accepted_quantity'] ?? 0;
            $row['compensation_method'] = ($complaint['compensation_method'] ?? '') !== '' ? $complaint['compensation_method'] : null;
        }
        try {
            $message = ComplaintUpdateMessage::fromComplaint($row, (string) $franchiseeClient['franchisee_uid']);
        } catch (\DomainException $e) {
            return $this->shopResult((int) $id, $complaint, false, null, self::invalidMessage($e), null);
        }
        $r = $this->postDecision($franchiseeClient, $message);
        return $this->shopResult((int) $id, $complaint, $r['sent'], $r['code'], $r['message'], isset($message['accepted_qty']) ? (float) $message['accepted_qty'] : null);
    }

    /** Une décision que le panel ne peut pas recevoir : ce qui ne va pas, en clair. */
    private static function invalidMessage(\DomainException $e): string
    {
        return 'Nie wysłano — ' . (['INVALID_COMPLAINT_ACCEPTED_QUANTITY' => 'ilość uznana jest niepoprawna albo większa niż zgłoszona',
            'INVALID_COMPLAINT_COMPENSATION' => 'nieznana forma rekompensaty'][$e->getMessage()] ?? 'niepełne dane decyzji (klucz, status albo data)') . '.';
    }

    /** Ce qui manque au client pour parler à sa boutique (adresse, clé, identifiant), ou null. */
    private function shopConfigError(array $client): ?string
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
        $pullUrl = rtrim((string) $credentials['webhooks_base_url'], '/') . '/webhooks/material-suppliers/complaints/update';
        [$code, $body, $curlErr] = $this->httpPostJson($pullUrl, $jsonPayload, [
            'X-Shop-Uid: ' . $client['franchisee_uid'],
            'X-Signature: ' . $sig,
        ]);
        // Une boutique qui renvoie le message reçu dans son erreur : sa clé n'entre ni au journal ni à l'écran.
        $body = str_replace($secretHex, '***', (string) $body);

        if ($curlErr || $code < 200 || $code >= 300) {
            error_log(date('Y-m-d H:i:s') . '[manual_complaint_update] pull failed code=' . $code . ' err=' . $curlErr . ' url=' . $pullUrl
                . ' body=' . mb_substr((string) $body, 0, 500));
            return ['sent' => false, 'code' => $code ?: null, 'message' => ($code ? 'HTTP ' . $code . ': ' : '') . self::panelMessage((string) $body, $curlErr)];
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
        return ['key' => $key, 'sent' => $r['sent'], 'code' => $r['code'], 'message' => $message];
    }

    /** Le résultat d'un envoi, gardé sur la réclamation (n_complaint_shop_sync). */
    private function shopResult(int $id, array $complaint, bool $sent, ?int $code, string $message, ?float $qty): array
    {
        $this->shopSync->record($id, $sent, $code, $message, $complaint['acceptance_status'] ?? null, $qty);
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
