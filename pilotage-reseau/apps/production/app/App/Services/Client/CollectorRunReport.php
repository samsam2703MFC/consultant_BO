<?php
declare(strict_types=1);

namespace App\Services\Client;

/** Bounded diagnostics: never include credentials, response bodies or raw exception messages. */
final class CollectorRunReport
{
    private const IMPORT_CODES = ['INVALID_ORDER_DATA', 'INVALID_ORDER_DATE', 'INVALID_ORDER_PRODUCTS',
        'INVALID_ORDER_PRODUCT_QUANTITY', 'INVALID_ORDER_PRODUCT_PRICE', 'CLIENT_NOT_FOUND', 'ORDER_NOT_FOUND', 'ORDER_NOT_LINKED_WITH_WDT',
        'WDT_NOT_FOUND', 'WDT_PRODUCTS_NOT_FOUND', 'PRODUCT_NOT_FOUND_IN_WDT',
        'INVALID_COMPLAINT_TYPE', 'INVALID_COMPLAINT_ATTACHMENT', 'COMPLAINT_ATTACHMENT_MISMATCH',
        'INSERT_COMPLAINT_ATTACHMENT_ERROR', 'INSERT_COMPLAINT_ERROR', 'INSERT_ORDER_ERROR',
        'INSERT_ORDER_PRODUCT_ERROR', 'INSERT_PROFORMA_ERROR'];

    /** Bounded, allowlisted history diagnostics; never persist payloads, URLs or exception messages. */
    public static function safeErrors(mixed $errors): array
    {
        if (!is_array($errors)) { return []; }
        $safe=[];
        $phases=['clients','configuration','collect','pull','item','import','ack_done','ack_fail'];
        $codes=array_merge(self::IMPORT_CODES,['IMPORT_FAILED','CLIENTS_UNAVAILABLE','INVALID_CREDENTIALS_JSON',
            'INVALID_WEBHOOK_URL','INVALID_SECRET','MISSING_SHOP_UID','COLLECT_FAILED','COLLECT_EXCEPTION',
            'TRANSPORT_ERROR','HTTP_ERROR','INVALID_JSON','INVALID_RESPONSE','INVALID_RETRY_RESPONSE',
            'INVALID_ITEM','RETRY_PROTOCOL_MISMATCH']);
        foreach (array_slice($errors,0,5) as $error) {
            if (!is_array($error) || !in_array($error['phase'] ?? null,$phases,true)
                || !in_array($error['code'] ?? null,$codes,true)) { continue; }
            $entry=['phase'=>$error['phase'],'code'=>$error['code']];
            if (is_int($error['client_id'] ?? null) && $error['client_id']>0) { $entry['client_id']=$error['client_id']; }
            if (is_int($error['http_code'] ?? null) && $error['http_code']>=0 && $error['http_code']<=599) { $entry['http_code']=$error['http_code']; }
            if (is_string($error['item_key'] ?? null) && preg_match('/^[A-Za-z0-9._:-]{1,96}$/D',$error['item_key'])) {
                $entry['item_key']=$error['item_key'];
            }
            $safe[]=$entry;
        }
        return $safe;
    }
    private array $counts = [
        'clients_total' => 0, 'clients_succeeded' => 0, 'clients_failed' => 0,
        'received' => 0, 'imported' => 0, 'import_failed' => 0, 'invalid_items' => 0,
        'ack_done' => 0, 'ack_fail' => 0,
        'retry_waiting' => 0, 'retry_failed' => 0, 'retry_leased' => 0,
    ];
    private int $errorCount = 0;
    private array $errors = [];

    public function increment(string $counter, int $amount = 1): void
    {
        $this->counts[$counter] += $amount;
    }

    public function error(string $phase, string $code, ?int $httpCode = null, ?int $itemIndex = null, ?string $itemKey = null): void
    {
        $this->errorCount++;
        if (count($this->errors) < 5) {
            $this->errors[] = array_filter([
                'phase' => $phase, 'code' => $code, 'http_code' => $httpCode, 'item_index' => $itemIndex,
                'item_key' => $itemKey !== null && preg_match('/^[A-Za-z0-9._:-]{1,96}$/D', $itemKey) ? $itemKey : null,
            ], static fn($value): bool => $value !== null);
        }
    }

    public function merge(self $report, int $clientId): void
    {
        foreach ($report->counts as $counter => $count) {
            $this->counts[$counter] += $count;
        }
        $this->errorCount += $report->errorCount;
        foreach ($report->errors as $error) {
            if (count($this->errors) >= 5) { break; }
            $this->errors[] = $error + ['client_id' => $clientId];
        }
    }

    public function ok(): bool { return $this->errorCount === 0; }

    public function toArray(): array
    {
        return ['ok' => $this->ok()] + $this->counts + ['error_count' => $this->errorCount, 'errors' => $this->errors];
    }

    public function readItems(int $httpCode, string $body, ?string $transportError): ?array
    {
        if ($transportError || $httpCode < 200 || $httpCode >= 300) {
            $this->error('pull', $transportError ? 'TRANSPORT_ERROR' : 'HTTP_ERROR', $httpCode);
            return null;
        }
        $decoded = json_decode($body);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->error('pull', 'INVALID_JSON', $httpCode);
            return null;
        }
        if (!$decoded instanceof \stdClass || !isset($decoded->items) || !is_array($decoded->items)) {
            $this->error('pull', 'INVALID_RESPONSE', $httpCode);
            return null;
        }
        $items = json_decode($body, true)['items'];
        $this->increment('received', count($items));
        return $items;
    }

    public function acknowledge(int $httpCode, string $body, ?string $transportError, string $action, int $keysCount): void
    {
        if ($transportError || $httpCode < 200 || $httpCode >= 300) {
            $this->error('ack_' . $action, $transportError ? 'TRANSPORT_ERROR' : 'HTTP_ERROR', $httpCode);
            return;
        }
        $decoded = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->error('ack_' . $action, 'INVALID_JSON', $httpCode);
            return;
        }
        if (!is_array($decoded) || ($decoded['ok'] ?? null) !== true
            || !isset($decoded['updated']) || !is_int($decoded['updated']) || $decoded['updated'] < 0) {
            $this->error('ack_' . $action, 'INVALID_RESPONSE', $httpCode);
            return;
        }
        // Count accepted keys, not changed rows: an idempotent ACK may return updated=0.
        $this->increment('ack_' . $action, $keysCount);
    }

    public static function exceptionCode(\Throwable $exception): string
    {
        return in_array($exception->getMessage(), self::IMPORT_CODES, true) ? $exception->getMessage() : 'IMPORT_FAILED';
    }
}
