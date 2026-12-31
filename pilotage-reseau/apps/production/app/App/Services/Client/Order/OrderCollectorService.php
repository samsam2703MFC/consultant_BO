<?php

namespace App\Services\Client\Order;

use App\Exceptions\CustomException;
use App\Repositories\Client\ClientRepository;
use App\Repositories\Client\Order\OrderCollectIssueRepository;
use App\Repositories\Client\Order\OrderRepository;
use App\Repositories\Document\Proforma\ProformaOutboxRepository;
use App\Services\Client\CollectorRetryBatch;
use App\Services\Client\CollectorRunReport;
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

    /**
     * Un passage complet. Rend les compteurs et codes d'erreur gardés dans l'historique (CollectorRunReport::toArray), ou
     * ['busy' => true] si un autre passage est en cours ; le bilan en clair pour l'écran est dans lastReport().
     */
    public function runCollector(int $limit = 50): array
    {
        return $this->pass('order_collector', $limit);
    }

    private function pass(string $tag, int $limit): array
    {
        $this->report = self::EMPTY_REPORT;
        $this->run = new CollectorRunReport();
        $franchiseeClients = $this->clientRepository->getFranchisee();
        if (!is_array($franchiseeClients)) {
            $this->run->error('clients', 'CLIENTS_UNAVAILABLE');
            return $this->run->toArray();
        }
        if (!$franchiseeClients) {
            return $this->run->toArray();
        }
        // [445] Un passage à la fois (cron ou bouton) : deux passages simultanés importaient la même commande deux fois.
        if (!$this->issues->tryCollectorLock()) {
            error_log(date('Y-m-d H:i:s') . '[' . $tag . '] skipped: another collection is running');
            return ['busy' => true];
        }
        $this->report['shops'] = count($franchiseeClients);
        $this->report['disconnected'] = $this->disconnectedShops();
        try {
            $this->collectAll($franchiseeClients, $tag, $limit);
        } finally {
            $this->issues->releaseCollectorLock();
        }
        return $this->run->toArray();
    }

    /**
     * [261] « Pobierz zamówienia » : bilan réel du passage, boutique par boutique — sans lui, le bouton annonçait un
     * succès alors qu'aucune boutique n'avait d'adresse ni de clé (rien n'était récupéré).
     * @return array{shops:int, not_configured:int, unreachable:int, answered:int, imported:int, failed:int}
     */
    public function runManualCollector(int $limit = 50): array
    {
        $run = $this->pass('order_manual_collector', $limit);
        if (!empty($run['busy'])) {
            throw new CustomException('COLLECTOR_BUSY', 'errors', 409);
        }
        if ($run['clients_total'] === 0) {
            throw new CustomException($run['ok'] ? 'MISSING_FRANCHISE' : 'CLIENTS_UNAVAILABLE', 'errors', 500);
        }
        return $this->report;
    }

    /** Bilan en clair du dernier passage. [445] failures : « commande — raison » ; errors : « boutique — raison ». */
    public function lastReport(): array
    {
        return $this->report;
    }

    /** Boutiques reliées mais non lues (fiche inactive ou sans réseau). Information du bilan : un échec ici n'arrête rien. @return list<string> */
    private function disconnectedShops(): array
    {
        try {
            return array_map(static fn(array $c) => (trim((string) ($c['company'] ?? '')) ?: 'klient #' . (int) $c['id'])
                . ((int) $c['active'] === 1 ? ' (karta klienta bez sieci)' : ' (karta klienta nieaktywna)'), $this->clientRepository->disconnectedShops());
        } catch (\Throwable $e) {
            error_log('[order_collector] disconnected shops: ' . $e->getMessage());
            return [];
        }
    }

    private const EMPTY_REPORT = ['shops' => 0, 'not_configured' => 0, 'unreachable' => 0, 'answered' => 0, 'imported' => 0, 'failed' => 0,
        'retry_waiting' => 0, 'retry_failed' => 0, 'failures' => [], 'errors' => [], 'disconnected' => []];
    private array $report = self::EMPTY_REPORT;

    /** Compteurs et codes d'erreur du passage (historique), et ceux de la boutique en cours. */
    private ?CollectorRunReport $run = null;
    private ?CollectorRunReport $shopRun = null;

    /** [445] Raisons d'échec d'un import, en clair (polonais, comme l'écran). */
    private const IMPORT_REASONS = [
        'CLIENT_NOT_FOUND' => 'nieznany sklep (franchisee_uid) w ERP',
        'INSERT_ORDER_ERROR' => 'zapis zamówienia nieudany',
        'INSERT_ORDER_PRODUCT_ERROR' => 'zapis pozycji nieudany',
        'INSERT_PROFORMA_ERROR' => 'proforma nie została utworzona',
        'UNKNOWN_ORDER_PRODUCTS' => 'żaden produkt zamówienia nie istnieje w ERP — sprawdź numery produktów w sklepie',
        'MISSING_CLIENT_TAX_NUMBER' => 'brak NIP / VAT — uzupełnij kartę klienta',
        'MISSING_DELIVERY_DATE' => 'brak daty dostawy w zamówieniu sklepu',
        'INVALID_ORDER_DATA' => 'niepełne dane zamówienia',
        'INVALID_ORDER_PRODUCTS' => 'nieprawidłowa lista produktów',
        'INVALID_ORDER_PRODUCT_QUANTITY' => 'nieprawidłowa ilość kartonów',
        'INVALID_ORDER_PRODUCT_PRICE' => 'nieprawidłowa cena',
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
        if (($r['retry_waiting'] ?? 0) + ($r['retry_failed'] ?? 0) > 0) $parts[] = 'Ponowienia w sklepach — czekają : ' . (int) ($r['retry_waiting'] ?? 0) . ', nieudane : ' . (int) ($r['retry_failed'] ?? 0) . '.';
        // [445] Pourquoi : chaque commande refusée et chaque boutique en erreur, avec la raison.
        foreach (array_slice($r['failures'] ?? [], 0, 15) as $f) $parts[] = "\n• " . $f;
        foreach (array_slice($r['errors'] ?? [], 0, 15) as $e) $parts[] = "\n• " . $e;
        // Sklep podłączony, ale wyłączony w karcie klienta : jego zamówienia czekają u niego.
        if (!empty($r['disconnected'])) $parts[] = "\nSklepy wyłączone, ich zamówienia nie są pobierane : " . implode(', ', array_slice($r['disconnected'], 0, 15)) . '.';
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
            $shopUid = (string) ($franchiseeClient['franchisee_uid'] ?? '');
            $who = trim((string) ($franchiseeClient['company'] ?? '')) ?: ('klient #' . $clientId);
            $this->shopRun = new CollectorRunReport();
            $this->run->increment('clients_total');

            $missing = CollectorRunReport::configurationError($franchiseeClient);
            if ($missing !== null) {
                $text = match ($missing) {
                    'INVALID_SECRET' => 'Brak lub zły klucz sklepu w karcie klienta — zamówienia nie są pobierane.',
                    'MISSING_SHOP_UID' => 'Brak identyfikatora sklepu (franchisee_uid) — zamówienia nie są pobierane.',
                    default => 'Brak adresu webhooków sklepu w karcie klienta — zamówienia nie są pobierane.',
                };
                error_log(date('Y-m-d H:i:s') . '[' . $tag . '] ' . $missing . ' for client id=' . $clientId);
                $this->issues->record('config', $shopUid, $clientId, null, $text);
                $this->report['not_configured']++;
                $this->report['errors'][] = $who . ' : ' . $text;
                $this->shopRun->error('configuration', $missing);
            } else {
                $credentials = json_decode($franchiseeClient['credentials'], true);
                try {
                    $this->collectFromClient($shopUid, $credentials['webhooks_base_url'], $credentials['secret'], $limit, $clientId, $who);
                } catch (\Throwable $e) {
                    error_log(date('Y-m-d H:i:s') . '[' . $tag . '] collect error for ' . $shopUid . ': ' . $e->getMessage());
                    $this->issues->record('pull', $shopUid, $clientId, null, 'Błąd pobierania zamówień : ' . $e->getMessage());
                    $this->report['unreachable']++;
                    $this->report['errors'][] = $who . ' : błąd pobierania — ' . self::reasonText($e->getMessage());
                    $this->shopRun->error('collect', 'COLLECT_EXCEPTION');
                }
            }
            $this->run->increment($this->shopRun->ok() ? 'clients_succeeded' : 'clients_failed');
            $this->run->merge($this->shopRun, $clientId);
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
        $pullUrl = rtrim($baseUrl, '/') . '/webhooks/material-orders/pull';
        [$code, $body, $curlErr] = $this->httpPostJson($pullUrl, $raw, [
            'X-Shop-Uid: ' . $shopUid,
            'X-Signature: ' . $sig,
        ]);

        $items = $run->readItems($code, (string) $body, $curlErr);
        if ($curlErr || $code < 200 || $code >= 300) {
            error_log(date('Y-m-d H:i:s') . '[order_collector] pull failed code=' . $code . ' err=' . $curlErr . ' url=' . $pullUrl);
            $this->issues->record('pull', $shopUid, $clientId, null, 'Sklep nie odpowiada na pobieranie zamówień : ' . ($curlErr ?: 'HTTP ' . $code));
            $this->report['unreachable']++;
            $this->report['errors'][] = ($who ?? $shopUid) . ' : sklep nie odpowiada — ' . ($curlErr ?: 'HTTP ' . $code . self::bodyHint((string) $body));
            return false;
        }
        // [445] Réponse 2xx illisible (page HTML, maintenance…) : une erreur de la boutique (avant, elle passait pour
        // « rien à récupérer » et fermait les erreurs ouvertes).
        // Pareil pour un JSON sans liste « items » : ce n'est pas une file vide.
        if ($items === null) {
            $json = is_array(json_decode($body, true));
            $this->issues->record('pull', $shopUid, $clientId, null, $json ? 'Sklep odpowiedział, ale bez listy zamówień — nic nie pobrano.' : 'Sklep odpowiedział, ale odpowiedź nie jest JSON-em — nic nie pobrano.');
            $this->report['unreachable']++;
            $this->report['errors'][] = ($who ?? $shopUid) . ($json ? ' : odpowiedź sklepu bez listy zamówień' : ' : odpowiedź sklepu nieczytelna (nie JSON)') . self::bodyHint((string) $body);
            return false;
        }
        try {
            $retry = new CollectorRetryBatch($body, $items, $run);
        } catch (\InvalidArgumentException) {
            $run->error('pull', 'INVALID_RETRY_RESPONSE');
            $this->issues->record('pull', $shopUid, $clientId, null, 'Sklep podał nieprawidłowe dane ponowień — nic nie pobrano.');
            $this->report['unreachable']++;
            $this->report['errors'][] = ($who ?? $shopUid) . ' : nieprawidłowe dane ponowień ze sklepu — nic nie pobrano';
            return false;
        }
        // La boutique répond : ses erreurs de configuration et de récupération sont réglées.
        $this->issues->close(['config', 'pull'], $shopUid);
        $this->report['answered']++;
        foreach (['retry_waiting', 'retry_failed'] as $k) $this->report[$k] += $run->toArray()[$k];
        if (!$items) {
            return true; // nic do roboty
        }


        // 4) Import
        $doneKeys = [];
        $failKeys = [];
        $failReasons = [];
        $sentReasons = []; // dit à la boutique : un code connu avec son détail, jamais le texte brut d'une erreur interne
        // Reçus du protocole 2 (rang de la ligne → commande importée ou refusée) ; vides quand la boutique ne l'annonce pas.
        $doneReceipts = [];
        $failReceipts = [];

        foreach ($items as $itemIndex => $item) {
            $item = is_array($item) ? $item : [];
            $payload = $item['payload'] ?? null;
            $orderKey = $item['order_key'] ?? (is_array($payload) ? ($payload['order_key'] ?? null) : null);
            if (!$payload && is_string($item['payload_json'] ?? null)) {
                $payload = json_decode($item['payload_json'], true);
            }
            if (!is_string($orderKey) || $orderKey === '') $orderKey = null;

            if ($orderKey === null || !is_array($payload)) {
                $run->increment('invalid_items');
                $run->error('item', 'INVALID_ITEM', null, $itemIndex, $orderKey);
                if ($retry->enabled()) $failReceipts[] = $retry->receipt($itemIndex, 'INVALID_ITEM');
                if ($orderKey === null) {
                    // Sans numéro, la ligne ne peut pas être refusée par sa clé : elle est au moins dite.
                    $this->report['errors'][] = ($who ?? $shopUid) . ' : zamówienie bez numeru — ' . self::reasonText('bad-row-shape');
                } else {
                    $failKeys[] = $orderKey;
                    $failReasons[$orderKey] = $sentReasons[$orderKey] = 'bad-row-shape';
                    $this->issues->record('import', $shopUid, $clientId, (string) $orderKey, 'Zamówienie ' . $orderKey . ' odrzucone : nieprawidłowe dane od sklepu.');
                    $this->report['failures'][] = ($who ?? $shopUid) . ' · ' . $orderKey . ' — ' . self::reasonText('bad-row-shape');
                }
                continue;
            }

            try {
                // Twoja logika – idempotentnie po order_key!
                $idOrder = $this->orderService->insertOrderFromCollector([
                    'franchisee_uid' => $shopUid,
                    'order_batch_key' => $payload['order_batch_key'] ?? null,
                    'batch_index' => $payload['batch_index'] ?? null,
                    'order_key' => $orderKey,
                    'expected_date' => self::sqlDate($payload['expected_date'] ?? null, false),
                    'order_date' => self::sqlDate($payload['order_date'] ?? null, true) ?? date('Y-m-d H:i:s'),
                    'products' => $payload['products'] ?? [],
                    'order_description' => $payload['order_description'] ?? "",
                ]);
                if (!$idOrder) throw new CustomException('INSERT_ORDER_ERROR', 'errors', 500);
                $run->increment('imported');
                $doneKeys[] = $orderKey;
                if ($retry->enabled()) $doneReceipts[] = $retry->receipt($itemIndex);
                $this->issues->close(['import'], $shopUid, (string) $orderKey);
            } catch (\Throwable $e) {
                $run->increment('import_failed');
                $run->error('import', CollectorRunReport::exceptionCode($e), null, $itemIndex, $orderKey);
                if ($retry->enabled()) $failReceipts[] = $retry->receipt($itemIndex, CollectorRunReport::receiptCode($e));
                $failKeys[] = $orderKey;
                $failReasons[$orderKey] = substr(preg_replace('/\s+/', ' ', $e->getMessage()), 0, 200);
                $sentReasons[$orderKey] = CollectorRunReport::exceptionCode($e) === 'IMPORT_FAILED' ? 'IMPORT_FAILED' : $failReasons[$orderKey];
                error_log(date('Y-m-d H:i:s') . '[order_collector] import failed for ' . $orderKey . ': ' . $e->getMessage());
                $this->issues->record('import', $shopUid, $clientId, (string) $orderKey, 'Zamówienie ' . $orderKey . ' nie zostało zaimportowane : ' . self::reasonText($failReasons[$orderKey]));
                $this->report['failures'][] = ($who ?? $shopUid) . ' · ' . $orderKey . ' — ' . self::reasonText($failReasons[$orderKey]);
                continue;
            }
        }

        $this->report['imported'] += count(array_unique($doneKeys));
        $this->report['failed'] += count(array_unique($failKeys));

        // 5) ACK (DONE) — nic nie psujemy, gdy się nie uda : import MUSI być idempotentny
        if ($doneKeys) {
            $doneKeys = array_values(array_unique($doneKeys));
            $this->acknowledge($retry, 'done', ['order_keys' => $doneKeys, 'action' => 'done'], $doneReceipts, $doneKeys, $shopUid, $baseUrl, $secretHex, $clientId, $who);
        }

        // 6) ACK (FAIL)
        if ($failKeys || $failReceipts) {
            $failKeys = array_values(array_unique($failKeys));
            $this->acknowledge($retry, 'fail', ['order_keys' => $failKeys, 'action' => 'fail', 'reason' => $this->compactReasons($sentReasons)],
                $failReceipts, $failKeys, $shopUid, $baseUrl, $secretHex, $clientId, $who);
        }

        return true;
    }

    /** Confirme à la boutique les commandes prises (done) ou refusées (fail) ; une confirmation ratée est dite, la commande reste importée. */
    private function acknowledge(CollectorRetryBatch $retry, string $action, array $body, array $receipts, array $keys, string $shopUid,
                                 string $baseUrl, string $secretHex, ?int $clientId, ?string $who): void
    {
        $raw = json_encode($retry->attach($body, $receipts), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        [$code, $reply, $err] = $this->httpPostJson(rtrim($baseUrl, '/') . '/webhooks/material-orders/ack', $raw, [
            'X-Shop-Uid: ' . $shopUid,
            'X-Signature: ' . hash_hmac('sha256', $raw, hex2bin($secretHex)),
        ]);
        $ok = $retry->acknowledge($this->shopRun, (int) $code, (string) $reply, $err, $action, count($receipts ?: $keys));
        $what = $action === 'done' ? 'przyjęcia zamówień' : 'odrzucenia zamówień';
        if (!$ok) {
            error_log(date('Y-m-d H:i:s') . '[order_collector] ack(' . $action . ') failed code=' . $code . ' err=' . $err);
            $this->report['errors'][] = ($who ?? $shopUid) . ' : sklep nie potwierdził ' . $what . ' — ' . ($err ?: 'HTTP ' . $code . self::bodyHint((string) $reply));
        }
        try {
            if ($ok) $this->issues->close(['ack'], $shopUid, $action);
            else $this->issues->record('ack', $shopUid, $clientId, $action, 'Sklep nie potwierdził ' . $what . ' (' . ($err ?: 'HTTP ' . $code) . ') — ' . ($action === 'done' ? 'zamówienia są w ERP, ' : '') . 'próba przy następnym pobraniu.');
        } catch (\Throwable $e) {
            // Avant la migration 286 la nature « ack » n'existe pas : le journal ne doit pas arrêter l'import des autres boutiques.
            error_log(date('Y-m-d H:i:s') . '[order_collector] issue not recorded: ' . $e->getMessage());
        }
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

    /** Appel HTTP de la boutique (protégé : remplacé par les tests). */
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
