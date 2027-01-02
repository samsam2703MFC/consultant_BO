<?php
declare(strict_types=1);

namespace App\Services\Shipping;

/**
 * Wynik jednej palety : czy jest na fakturze, na czyjej i czy nie dwa razy. Bez bazy i bez stanu (tests/pallet_invoices_test.php).
 *
 *  - WDT zastąpiona (n_wdt_superseded) nie liczy się, chyba że obie są w prawdziwym KSeF : wtedy obie są fakturami ;
 *    liczy się też, gdy jest w KSeF, a nowa WDT nie ma tej palety ;
 *  - dwie WDT to podwójna faktura tylko wtedy, gdy razem mają więcej kartonów niż paleta (20 + 12 z 32 = jedna paleta na dwóch fakturach) ;
 *  - karton przeniesiony na inną paletę i policzony na obu to też podwójna faktura ;
 *  - jedna paleta może mieć kilka uwag.
 */
final class PalletInvoiceCheck
{
    public const SHIPPED = 3;
    public const FLAGS = ['double', 'none', 'client', 'count', 'check'];
    private const IN_KSEF = ['accepted', 'submitted', 'processing'];

    /**
     * @param ?array{status:int, date:string, customer_id:int} $pallet null : palety nie ma już w ERP
     * @param list<array{id:int, customer_id:int, in_ksef:bool, superseded_by:?int, new_in_ksef:bool, items:array<int,int>}> $docs items : produkt → kartony
     * @param array<int, int> $content produkt → kartony teraz na palecie
     * @param array<int, array<int, int>> $moved produkt → paleta, na której karton jest teraz → kartony
     * @param array<int, array<int, int>> $billedOn inna paleta → produkt → kartony na jej ważnych fakturach
     * @return array{flags:list<string>, active:list<int>, extra_cartons:int, shared:array<int,int>, diff:array<int,int>, reason:?string}
     */
    public static function verdict(?array $pallet, array $docs, array $content, array $moved, array $billedOn, string $today): array
    {
        $active = self::active($docs);
        $flags = [];
        $diff = [];
        $shared = [];
        $extra = 0;
        $reason = null;
        $onPallet = array_sum($content);

        if ($active) {
            $products = array_keys($content);
            foreach ($active as $d) $products = [...$products, ...array_keys($d['items'])];
            foreach (array_unique($products) as $p) {
                $quantities = array_map(static fn(array $d) => $d['items'][$p] ?? 0, $active);
                $real = $content[$p] ?? 0;
                // Ponad to, co jest na palecie (i ponad największą z faktur) : policzone drugi raz.
                $once = min(array_sum($quantities), max($real, ...$quantities));
                $extra += array_sum($quantities) - $once;
                // Karton zeskanowany tutaj, a teraz na innej palecie, która też ma fakturę z tym produktem.
                $over = max(0, $once - $real);
                foreach ($moved[$p] ?? [] as $other => $n) {
                    $n = min($over, $n, $billedOn[$other][$p] ?? 0);
                    if ($n <= 0) continue;
                    $shared[$other] = ($shared[$other] ?? 0) + $n;
                    $over -= $n;
                }
                if ($once < $real) $diff[$p] = $once - $real;
                elseif ($over > 0) $diff[$p] = $over;
            }
            if ($extra > 0 || $shared) $flags[] = 'double';
            if ($pallet && array_filter($active, static fn(array $d) => $d['customer_id'] !== $pallet['customer_id'])) $flags[] = 'client';
            // Palety usuniętej z ERP nie ma z czym porównać.
            if ($diff && ($pallet || $onPallet)) $flags[] = 'count';
            if (!$pallet) $reason = 'deleted';
            elseif ($pallet['status'] !== self::SHIPPED) $reason = 'not_shipped';
        } elseif ($onPallet > 0 && $pallet) {
            if ($pallet['status'] === self::SHIPPED) $flags[] = 'none';
            elseif ($pallet['date'] < $today) $reason = 'overdue';
        }
        if ($reason) $flags[] = 'check';
        return ['flags' => $flags, 'active' => array_column($active, 'id'), 'extra_cartons' => $extra, 'shared' => $shared, 'diff' => $diff, 'reason' => $reason];
    }

    /** Faktury, które się liczą. @return list<array> */
    public static function active(array $docs): array
    {
        $here = array_column($docs, 'id');
        return array_values(array_filter($docs, static fn(array $d) => $d['superseded_by'] === null
            || ($d['in_ksef'] && ($d['new_in_ksef'] || !in_array($d['superseded_by'], $here, true)))));
    }

    /** Przyjęta albo w drodze w prawdziwym KSeF (środowisko testowe się nie liczy). */
    public static function inKsef(?string $status, ?string $environment): bool
    {
        return $environment === 'production' && in_array($status, self::IN_KSEF, true);
    }
}
