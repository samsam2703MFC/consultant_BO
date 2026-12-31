<?php
declare(strict_types=1);

namespace App\Services\Client;

/** Negotiate per response. Never send failure receipts to an unadvertised legacy API. */
final class CollectorRetryBatch
{
    private bool $enabled = false;
    private array $items = [];

    public function __construct(string $body, array $items, CollectorRunReport $report)
    {
        $response = json_decode($body, true);
        if (!array_key_exists('retry_protocol', $response)) { return; }
        if ($response['retry_protocol'] !== 2 || !is_array($response['retry_summary'] ?? null)) {
            throw new \InvalidArgumentException('INVALID_RETRY_RESPONSE');
        }
        foreach (['waiting', 'failed', 'leased'] as $state) {
            if (!is_int($response['retry_summary'][$state] ?? null) || $response['retry_summary'][$state] < 0) {
                throw new \InvalidArgumentException('INVALID_RETRY_RESPONSE');
            }
        }
        $seen = [];
        foreach ($items as $index => $item) {
            if (!is_array($item) || !is_int($item['id'] ?? null) || $item['id'] <= 0
                || !is_string($item['retry_token'] ?? null) || !preg_match('/^[a-f0-9]{64}$/D', $item['retry_token'])
                || isset($seen[$item['id']])) {
                throw new \InvalidArgumentException('INVALID_RETRY_RESPONSE');
            }
            $seen[$item['id']] = true;
            $this->items[$index] = ['id' => $item['id'], 'token' => $item['retry_token']];
        }
        foreach (['waiting', 'failed', 'leased'] as $state) { $report->increment('retry_' . $state, $response['retry_summary'][$state]); }
        $this->enabled = true;
    }

    public function enabled(): bool { return $this->enabled; }

    public function receipt(int $index, ?string $code = null): array
    {
        return $this->items[$index] + ($code !== null ? ['error_code' => $code] : []);
    }

    public function attach(array $body, array $receipts): array
    {
        return $this->enabled ? $body + ['retry_protocol' => 2, 'receipts' => $receipts] : $body;
    }

    public function acknowledge(CollectorRunReport $report, int $status, string $body, ?string $transportError, string $action, int $count): bool
    {
        $response = json_decode($body, true);
        if ($this->enabled && !$transportError && $status >= 200 && $status < 300 && is_array($response)
            && ($response['retry_protocol'] ?? null) !== 2) {
            $report->error('ack_' . $action, 'RETRY_PROTOCOL_MISMATCH', $status);
            return false;
        }
        return $report->acknowledge($status, $body, $transportError, $action, $count, $this->enabled);
    }
}
