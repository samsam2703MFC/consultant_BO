<?php
declare(strict_types=1);

namespace App\Services\Shipping;

use App\Repositories\Ksef\KsefSubmissionRepository;

/**
 * Wynik jednej palety : czy jest na fakturze, na czyjej i czy nie dwa razy. Bez bazy i bez stanu (tests/pallet_invoices_test.php).
 *
 *  - WDT zastąpiona (n_wdt_superseded) nie liczy się, chyba że ona i któraś nowsza są w prawdziwym KSeF : wtedy obie są
 *    fakturami ; liczy się też, gdy jest w KSeF, a nowsze WDT nie mają tej palety ;
 *  - ten sam produkt palety na dwóch WDT : podwójnie, gdy razem jest więcej kartonów niż na palecie ; w przeciwnym razie do
 *    sprawdzenia, bo ERP wpisuje na WDT zawsze całą paletę (mogła urosnąć później) ;
 *  - te same kartony na dwóch paletach i na fakturze obu to też podwójna faktura ;
 *  - jedna paleta może mieć kilka uwag.
 */
final class PalletInvoiceCheck
{
    public const SHIPPED = 3;
    public const FLAGS = ['double', 'none', 'client', 'count', 'check'];

    /**
     * @param ?array{status:int, date:string, customer_id:int} $pallet null : palety nie ma już w ERP
     * @param list<array{id:int, customer_id:int, in_ksef:bool, borrowed:bool, newer:list<int>, new_in_ksef:bool, items:array<int,int>}> $docs items : produkt → kartony
     * @param array<int, int> $content produkt → kartony teraz na palecie
     * @param array<int, array<int, int>> $moved produkt → inna paleta z tymi samymi kartonami → kartony
     * @param array<int, array<int, int>> $billedOn inna paleta → produkt → kartony na jej ważnych fakturach
     * @return array{flags:list<string>, active:list<int>, extra_cartons:int, shared:array<int,int>, diff:array<int,int>, reasons:list<string>}
     */
    public static function verdict(?array $pallet, array $docs, array $content, array $moved, array $billedOn, string $today): array
    {
        $active = self::active($docs);
        $flags = [];
        $diff = [];
        $shared = [];
        $extra = 0;
        $reasons = [];
        $again = false;
        $onPallet = array_sum($content);

        if ($active) {
            $products = array_keys($content);
            foreach ($active as $d) $products = [...$products, ...array_keys($d['items'])];
            foreach (array_unique($products) as $p) {
                $quantities = array_map(static fn(array $d) => $d['items'][$p] ?? 0, $active);
                $real = $content[$p] ?? 0;
                $again = $again || count(array_filter($quantities)) > 1;
                // Ponad to, co jest na palecie (i ponad największą z faktur) : policzone drugi raz.
                $once = min(array_sum($quantities), max($real, ...$quantities));
                $extra += array_sum($quantities) - $once;
                // Kartony, których tu już nie ma, a są na fakturze innej palety.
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
            if (!$pallet) $reasons[] = 'deleted';
            elseif ($pallet['status'] !== self::SHIPPED) $reasons[] = 'not_shipped';
            if ($again && !$extra) $reasons[] = 'again';
            if (array_filter($docs, static fn(array $d) => $d['in_ksef'] && $d['newer'] && !in_array($d, $active, true))) $reasons[] = 'old_in_ksef';
            elseif (array_filter($active, static fn(array $d) => $d['borrowed'])) $reasons[] = 'borrowed';
        } elseif ($onPallet > 0 && $pallet) {
            if ($pallet['status'] === self::SHIPPED) $flags[] = 'none';
            elseif ($pallet['date'] < $today) $reasons[] = 'overdue';
        }
        if ($reasons) $flags[] = 'check';
        return ['flags' => $flags, 'active' => array_column($active, 'id'), 'extra_cartons' => $extra, 'shared' => $shared, 'diff' => $diff, 'reasons' => $reasons];
    }

    /** Faktury, które się liczą. @return list<array> */
    public static function active(array $docs): array
    {
        $here = array_column($docs, 'id');
        return array_values(array_filter($docs, static fn(array $d) => !$d['newer']
            || ($d['in_ksef'] && ($d['new_in_ksef'] || !array_intersect($d['newer'], $here)))));
    }

    /** Jest albo może być w prawdziwym KSeF, jak w reszcie ERP (środowisko testowe się nie liczy). */
    public static function inKsef(?string $status, ?string $environment): bool
    {
        return KsefSubmissionRepository::locksDocument(['status' => $status, 'environment' => $environment]);
    }
}
