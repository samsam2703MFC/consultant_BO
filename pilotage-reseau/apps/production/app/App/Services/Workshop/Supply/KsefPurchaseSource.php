<?php
declare(strict_types=1);

namespace App\Services\Workshop\Supply;

use App\Services\Ksef\KsefPurchaseInvoiceService;

/**
 * Faktury zakupowe z KSeF przez istniejącą przeglądarkę (zapytanie o metadane jako nabywca) — tylko odczyt, nic nie jest
 * wysyłane do KSeF. search() : wszystkie faktury okresu według daty wystawienia ; storedSince() : nowe, według zapisu w KSeF.
 */
final class KsefPurchaseSource implements KsefIncrementalSource
{
    /** 8 × 250 faktur w okresie ; więcej = błąd zamiast listy bez części faktur. */
    private const MAX_PAGES = 8;

    public function __construct(private KsefPurchaseInvoiceService $ksef)
    {
    }

    public function search(string $from, string $to): array
    {
        $out = [];
        for ($page = 0; ; $page++) {
            if ($page >= self::MAX_PAGES) throw new \RuntimeException('Za dużo faktur w tym okresie (ponad ' . self::MAX_PAGES * KsefPurchaseInvoiceService::MAX_PAGE_SIZE . '). Wybierz krótszy okres.');
            $res = $this->ksef->list(['from' => $from, 'to' => $to, 'dateType' => 'Issue', 'subjectType' => 'Subject2', 'pageOffset' => $page, 'pageSize' => KsefPurchaseInvoiceService::MAX_PAGE_SIZE]);
            foreach ($res['invoices'] as $i) if (($row = self::row($i)) !== null) $out[] = $row;
            if (empty($res['hasMore'])) break;
        }
        return $out;
    }

    public function environment(): string
    {
        return $this->ksef->environment();
    }

    public function storedSince(string $from): array
    {
        $res = $this->ksef->storedSince($from);
        $rows = [];
        foreach ($res['invoices'] as $i) {
            if (($row = self::row($i)) === null) continue;
            $stored = (string) ($i['permanentStorageDate'] ?? '');
            $rows[] = $row + ['stored_at' => $stored !== '' ? gmdate('Y-m-d H:i:s', (int) strtotime($stored)) : $res['until']];
        }
        return ['invoices' => $rows] + $res;
    }

    /** @return array<string,mixed>|null */
    private static function row(mixed $i): ?array
    {
        $number = is_array($i) ? (string) ($i['ksefNumber'] ?? $i['ksefReferenceNumber'] ?? '') : '';
        if ($number === '') return null;
        $seller = is_array($i['seller'] ?? null) ? $i['seller'] : [];
        return ['ksef_number' => $number, 'number' => $i['invoiceNumber'] ?? null, 'issue_date' => isset($i['issueDate']) ? substr((string) $i['issueDate'], 0, 10) : null,
            'seller_nip' => $seller['nip'] ?? null, 'seller_name' => $seller['name'] ?? null,
            'net' => isset($i['netAmount']) ? (float) $i['netAmount'] : null, 'gross' => isset($i['grossAmount']) ? (float) $i['grossAmount'] : null,
            'currency' => $i['currency'] ?? null];
    }

    public function xml(string $ksefNumber): string
    {
        return $this->ksef->invoiceXml($ksefNumber);
    }
}
