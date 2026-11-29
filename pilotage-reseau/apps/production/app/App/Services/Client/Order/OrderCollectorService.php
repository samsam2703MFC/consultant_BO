<?php

namespace App\Services\Client\Order;

use App\Exceptions\CustomException;
use App\Repositories\Client\ClientRepository;
use App\Repositories\Client\Order\OrderCollectIssueRepository;
use App\Repositories\Client\Order\OrderRepository;
use App\Repositories\Document\Proforma\ProformaOutboxRepository;
use App\Services\Document\ProformaService;

class OrderCollectorService
{

    public function __construct(
        private ClientRepository $clientRepository,
        private OrderService     $orderService,
        private ProformaService  $proformaService,
        private ProformaOutboxRepository $proformaOutboxRepository,
        private OrderCollectIssueRepository $issues,
    )
    {
    }

    public function runCollector(int $limit = 50)
    {
        $franchiseeClients = $this->clientRepository->getFranchisee();
        if (empty($franchiseeClients)) {
            return;
        }
        // [445] Le bouton « Pobierz zamówienia » est en cours : ce passage est sauté (le suivant dans 5 minutes).
        if (!$this->issues->tryCollectorLock()) {
            error_log(date('Y-m-d H:i:s') . '[order_collector] skipped: another collection is running');
            return;
        }
        try {
            $this->collectAll($franchiseeClients, 'order_collector', $limit);
        } finally {
            $this->issues->releaseCollectorLock();
        }
    }

    /**
     * [261] « Pobierz zamówienia » : bilan réel du passage, boutique par boutique — sans lui, le bouton annonçait un
     * succès alors qu'aucune boutique n'avait d'adresse ni de clé (rien n'était récupéré).
     * @return array{shops:int, not_configured:int, unreachable:int, answered:int, imported:int, failed:int}
     */
    public function runManualCollector(int $limit = 50): array
    {
        $franchiseeClients = $this->clientRepository->getFranchisee();
        if (empty($franchiseeClients)) {
            throw new CustomException("MISSING_FRANCHISE", 'errors', 500);
        }
        // [445] Un passage à la fois (cron ou bouton) : deux passages simultanés importaient la même commande deux fois.
        if (!$this->issues->tryCollectorLock()) {
            throw new CustomException('COLLECTOR_BUSY', 'errors', 409);
        }
        $this->report = ['shops' => count($franchiseeClients), 'not_configured' => 0, 'unreachable' => 0, 'answered' => 0, 'imported' => 0, 'failed' => 0, 'failures' => [], 'errors' => []];
        try {
            $this->collectAll($franchiseeClients, 'order_manual_collector', $limit);
        } finally {
            $this->issues->releaseCollectorLock();
        }
        return $this->report;
    }

    /** Bilan du dernier passage (runManualCollector). [445] failures : « commande — raison » ; errors : « boutique — raison ». */
    private array $report = ['shops' => 0, 'not_configured' => 0, 'unreachable' => 0, 'answered' => 0, 'imported' => 0, 'failed' => 0, 'failures' => [], 'errors' => []];

    /** [445] Raisons d'échec d'un import, en clair (polonais, comme l'écran). */
    private const IMPORT_REASONS = [
        'CLIENT_NOT_FOUND' => 'nieznany sklep (franchisee_uid) w ERP',
        'INSERT_ORDER_ERROR' => 'zapis zamówienia nieudany',
        'INSERT_ORDER_PRODUCT_ERROR' => 'zapis pozycji nieudany',
        'INSERT_PROFORMA_ERROR' => 'proforma nie została utworzona',
        'BAD_DATE' => 'zła data od sklepu',
        'bad-row-shape' => 'nieprawidłowe dane od sklepu',
    ];

    /** « INSERT_FAILED: SQLSTATE… » → texte court lisible ; le code connu est traduit. */
    public static function reasonText(string $raw): string
    {
        $raw = trim((string) preg_replace('/\s+/', ' ', $raw));
        $code = (string) strtok($raw, ':');
        $label = self::IMPORT_REASONS[$code] ?? null;
        $rest = trim(substr($raw, strlen($code) + 1));
        return mb_substr($label !== null ? $label . ($rest !== '' ? ' (' . $rest . ')' : '') : $raw, 0, 240);
    }

    /** Phrase du bilan pour l'écran Zamówienia (polonais, comme l'interface). */
    public static function reportMessage(array $r): string
    {
        $parts = ['Sklepy : ' . $r['shops'] . '.'];
        if ($r['answered'] > 0) $parts[] = 'Odpowiedziały : ' . $r['answered'] . ', nowe zamówienia : ' . $r['imported'] . ($r['failed'] ? ', odrzucone : ' . $r['failed'] : '') . '.';
        if ($r['not_configured'] > 0) $parts[] = 'Bez adresu lub klucza sklepu w karcie klienta : ' . $r['not_configured'] . ' — nic nie pobrano z tych sklepów.';
        if ($r['unreachable'] > 0) $parts[] = 'Nie odpowiadają : ' . $r['unreachable'] . '.';
        // [445] Pourquoi : chaque commande refusée et chaque boutique en erreur, avec la raison.
        foreach (array_slice($r['failures'] ?? [], 0, 15) as $f) $parts[] = "\n• " . $f;
        foreach (array_slice($r['errors'] ?? [], 0, 15) as $e) $parts[] = "\n• " . $e;
        $parts[] = ($r['failures'] ?? []) || ($r['errors'] ?? []) ? "\nSzczegóły : Stan wysyłek › Sklepy." : 'Szczegóły : Stan wysyłek › Sklepy.';
        return implode(' ', $parts);
    }

    /**
     * Boutiques une par une : une boutique mal configurée ou qui ne répond pas n'arrête pas les autres. Chaque échec
     * va dans le journal du serveur ET dans Stan wysyłek (n_order_collect_issue) ; il se ferme seul au prochain succès.
     */
    private function collectAll(array $franchiseeClients, string $tag, int $limit): void
    {
        foreach ($franchiseeClients as $franchiseeClient) {
            $clientId = (int) $franchiseeClient['id'];
            $credentials = json_decode($franchiseeClient['credentials'] ?? '', true) ?? [];
            $secretHex = $credentials['secret'] ?? null;
            $webhookBaseUrl = $credentials['webhooks_base_url'] ?? null;
            $shopUid = (string) ($franchiseeClient['franchisee_uid'] ?? '');
            $who = trim((string) ($franchiseeClient['company'] ?? '')) ?: ('klient #' . $clientId);

            $config = match (true) {
                !$webhookBaseUrl || !filter_var($webhookBaseUrl, FILTER_VALIDATE_URL) => ['missing or invalid webhook_base_url', 'Brak adresu webhooków sklepu w karcie klienta — zamówienia nie są pobierane.'],
                !$secretHex || !preg_match('/^[0-9a-f]{64}$/i', $secretHex) => ['missing or invalid secret', 'Brak lub zły klucz sklepu w karcie klienta — zamówienia nie są pobierane.'],
                $shopUid === '' => ['missing shop_uid', 'Brak identyfikatora sklepu (franchisee_uid) — zamówienia nie są pobierane.'],
                default => null,
            };
            if ($config !== null) {
                error_log(date('Y-m-d H:i:s') . '[' . $tag . '] ' . $config[0] . ' for client id=' . $clientId);
                $this->issues->record('config', $shopUid, $clientId, null, $config[1]);
                $this->report['not_configured']++;
                $this->report['errors'][] = $who . ' : ' . $config[1];
                continue;
            }

            try {
                $this->collectFromClient($shopUid, $webhookBaseUrl, $secretHex, $limit, $clientId, $who);
            } catch (\Throwable $e) {
                error_log(date('Y-m-d H:i:s') . '[' . $tag . '] collect error for ' . $shopUid . ': ' . $e->getMessage());
                $this->issues->record('pull', $shopUid, $clientId, null, 'Błąd pobierania zamówień : ' . $e->getMessage());
                $this->report['unreachable']++;
                $this->report['errors'][] = $who . ' : błąd pobierania — ' . self::reasonText($e->getMessage());
            }
        }
    }

    public function collectFromClient(string $shopUid, string $baseUrl, ?string $secretHex, int $limit = 50, ?int $clientId = null, ?string $who = null): bool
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
        $pullUrl = rtrim($baseUrl, '/') . '/webhooks/material-orders/pull';
        [$code, $body, $curlErr] = $this->httpPostJson($pullUrl, $raw, [
            'X-Shop-Uid: ' . $shopUid,
            'X-Signature: ' . $sig,
        ]);

        if ($curlErr || $code < 200 || $code >= 300) {
            error_log(date('Y-m-d H:i:s') . '[order_collector] pull failed code=' . $code . ' err=' . $curlErr . ' url=' . $pullUrl);
            $this->issues->record('pull', $shopUid, $clientId, null, 'Sklep nie odpowiada na pobieranie zamówień : ' . ($curlErr ?: 'HTTP ' . $code));
            $this->report['unreachable']++;
            $this->report['errors'][] = ($who ?? $shopUid) . ' : sklep nie odpowiada — ' . ($curlErr ?: 'HTTP ' . $code . self::bodyHint((string) $body));
            return false;
        }
        $resp = json_decode($body, true);
        // [445] Réponse 2xx illisible (page HTML, maintenance…) : une erreur de la boutique (avant, elle passait pour
        // « rien à récupérer » et fermait les erreurs ouvertes).
        if (!is_array($resp)) {
            $this->issues->record('pull', $shopUid, $clientId, null, 'Sklep odpowiedział, ale odpowiedź nie jest JSON-em — nic nie pobrano.');
            $this->report['unreachable']++;
            $this->report['errors'][] = ($who ?? $shopUid) . ' : odpowiedź sklepu nieczytelna (nie JSON)' . self::bodyHint((string) $body);
            return false;
        }
        // La boutique répond : ses erreurs de configuration et de récupération sont réglées.
        $this->issues->close(['config', 'pull'], $shopUid);
        $this->report['answered']++;
        $items = $resp['items'] ?? [];
        if (!is_array($items) || !$items) {
            return true; // nic do roboty
        }


        // 4) Import
        $doneKeys = [];
        $failKeys = [];
        $failReasons = [];

        foreach ($items as $item) {
            $orderKey = $item['order_key'] ?? ($item['payload']['order_key'] ?? null);
            $payload = $item['payload'] ?? null;
            if (!$payload && isset($item['payload_json'])) {
                $payload = json_decode($item['payload_json'], true);
            }

            if (!$orderKey || !is_array($payload)) {
                if ($orderKey) {
                    $failKeys[] = $orderKey;
                    $failReasons[$orderKey] = 'bad-row-shape';
                    $this->issues->record('import', $shopUid, $clientId, (string) $orderKey, 'Zamówienie ' . $orderKey . ' odrzucone : nieprawidłowe dane od sklepu.');
                    $this->report['failures'][] = ($who ?? $shopUid) . ' · ' . $orderKey . ' — ' . self::reasonText('bad-row-shape');
                }
                continue;
            }

            try {
                // Twoja logika – idempotentnie po order_key!
                $this->orderService->insertOrderFromCollector([
                    'franchisee_uid' => $shopUid,
                    'order_batch_key' => $payload['order_batch_key'] ?? null,
                    'batch_index' => $payload['batch_index'] ?? null,
                    'order_key' => $orderKey,
                    'expected_date' => self::sqlDate($payload['expected_date'] ?? null, false),
                    'order_date' => self::sqlDate($payload['order_date'] ?? null, true) ?? date('Y-m-d H:i:s'),
                    'products' => $payload['products'] ?? [],
                    'order_description' => $payload['order_description'] ?? "",
                    'callback_url' => "/webhooks/material-orders/confirmation",
                    'secret' => $secretHex
                ]);
                $doneKeys[] = $orderKey;
                $this->issues->close(['import'], $shopUid, (string) $orderKey);
            } catch (\Throwable $e) {
                $failKeys[] = $orderKey;
                $failReasons[$orderKey] = substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 200);
                error_log(date('Y-m-d H:i:s') . '[order_collector] import failed for ' . $orderKey . ': ' . $e->getMessage());
                $this->issues->record('import', $shopUid, $clientId, (string) $orderKey, 'Zamówienie ' . $orderKey . ' nie zostało zaimportowane : ' . $failReasons[$orderKey]);
                $this->report['failures'][] = ($who ?? $shopUid) . ' · ' . $orderKey . ' — ' . self::reasonText($failReasons[$orderKey]);
                continue;
            }
        }

        $this->report['imported'] += count(array_unique($doneKeys));
        $this->report['failed'] += count(array_unique($failKeys));

        // 5) ACK (DONE)
        if ($doneKeys) {
            $ackBody = [
                'order_keys' => array_values(array_unique($doneKeys)),
                'action' => 'done',
            ];
            $ackRaw = json_encode($ackBody, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $ackSig = hash_hmac('sha256', $ackRaw, hex2bin($secretHex));
            $ackUrl = rtrim($baseUrl, '/') . '/webhooks/material-orders/ack';

            [$ackCode, , $ackErr] = $this->httpPostJson($ackUrl, $ackRaw, [
                'X-Shop-Uid: ' . $shopUid,
                'X-Signature: ' . $ackSig,
            ]);
            if ($ackErr || $ackCode < 200 || $ackCode >= 300) {
                // nic nie psujemy – import MUSI być idempotentny
                error_log(date('Y-m-d H:i:s') . '[order_collector] ack(done) failed code=' . $ackCode . ' err=' . $ackErr);
            }
        }

        // 6) ACK (FAIL)
        if ($failKeys) {
            $reason = $this->compactReasons($failReasons);
            $ackBody = [
                'order_keys' => array_values(array_unique($failKeys)),
                'action' => 'fail',
                'reason' => $reason,
            ];
            $ackRaw = json_encode($ackBody, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $ackSig = hash_hmac('sha256', $ackRaw, hex2bin($secretHex));
            $ackUrl = rtrim($baseUrl, '/') . '/webhooks/material-orders/ack';

            [$ackCode, , $ackErr] = $this->httpPostJson($ackUrl, $ackRaw, [
                'X-Shop-Uid: ' . $shopUid,
                'X-Signature: ' . $ackSig,
            ]);
            if ($ackErr || $ackCode < 200 || $ackCode >= 300) {
                error_log(date('Y-m-d H:i:s') . '[order_collector] ack(fail) failed code=' . $ackCode . ' err=' . $ackErr);
            }
        }

        return true;
    }

    /**
     * [445] Date de la boutique → format MySQL. « 2026-11-30 », « 2026-11-30 08:00:00 » ou ISO 8601 avec fuseau
     * (« 2026-11-30T07:00:00+00:00 », ramené à l'heure de Varsovie) ; vide → null ; illisible → BAD_DATE (la commande est
     * refusée avec cette raison au lieu d'une erreur SQL ou d'une date tronquée en silence).
     */
    public static function sqlDate(mixed $v, bool $withTime): ?string
    {
        if ($v === null || (is_string($v) && trim($v) === '')) return null;
        if (!is_string($v) || !preg_match('/^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2}(:\d{2}(\.\d+)?)?)?(Z|[+-]\d{2}:?\d{2})?$/', trim($v))) {
            throw new CustomException('BAD_DATE: ' . mb_substr(is_scalar($v) ? (string) $v : gettype($v), 0, 40), 'errors', 422);
        }
        $v = trim($v);
        try {
            $d = new \DateTimeImmutable($v, new \DateTimeZone('Europe/Warsaw'));
        } catch (\Exception) {
            throw new CustomException('BAD_DATE: ' . mb_substr($v, 0, 40), 'errors', 422);
        }
        if ((int) substr($v, 0, 4) < 2000 || !checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4))) {
            throw new CustomException('BAD_DATE: ' . mb_substr($v, 0, 40), 'errors', 422);
        }
        $d = $d->setTimezone(new \DateTimeZone('Europe/Warsaw'));
        return $withTime ? $d->format('Y-m-d H:i:s') : (strlen($v) === 10 ? $v : $d->format('Y-m-d'));
    }

    /** Début de la réponse de la boutique (message d'erreur), sans balises. */
    private static function bodyHint(string $body): string
    {
        $t = trim((string) preg_replace('/\s+/', ' ', strip_tags($body)));
        $j = json_decode($body, true);
        if (is_array($j)) $t = (string) ($j['message'] ?? $j['error'] ?? $j['description'] ?? $t);
        return $t !== '' ? ' : ' . mb_substr($t, 0, 120) : '';
    }

    private function httpPostJson(string $url, string $rawJson, array $extraHeaders = []): array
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

    private function compactReasons(array $reasons): string
    {
        $parts = [];
        foreach ($reasons as $k => $v) {
            $parts[] = $k . ': ' . $v;
            if (strlen(implode('; ', $parts)) > 500) break;
        }
        return substr(implode('; ', $parts), 0, 500);
    }

    public function enqueueProformaForRetry(string $shopUid, string $orderKey, string $uuid): void {
        $this->proformaOutboxRepository->insertOnDuplicate([
            'shop_uid'      => $shopUid,
            'order_key'     => $orderKey,
            'proforma_uuid' => $uuid,
            'status'        => 'pending',
        ]);
    }
}
