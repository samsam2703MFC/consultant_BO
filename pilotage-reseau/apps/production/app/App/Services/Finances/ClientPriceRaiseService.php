<?php
declare(strict_types=1);

namespace App\Services\Finances;

use App\Exceptions\CustomException;
use App\Repositories\Finances\ClientPriceRepository;

/**
 * « Podnieś wszystkie ceny » klienta o procent : podgląd (cena teraz → nowa cena), potem zapis dokładnie tego podglądu.
 * Odcisk podglądu chroni przed drugą podwyżką : po zapisie ceny są inne, więc ten sam formularz (podwójne kliknięcie,
 * odświeżona strona) jest odrzucony. Każda zmiana w historii cen (n_product_price_change, client_raise).
 */
final class ClientPriceRaiseService
{
    public const SOURCE = 'client_raise';
    /** Najwyżej tyle na raz : 105 zamiast 5 to pomyłka, nie podwyżka. */
    public const MAX_PERCENT = 50.0;

    public function __construct(private ClientPriceRepository $repo)
    {
    }

    /**
     * @return array{percent: float, rows: list<array{id: int, name: string, old: float, new: float, available: bool}>, unchanged: int, zero: int, token: string, last: ?string}
     */
    public function preview(int $customerId, mixed $percent): array
    {
        $percent = self::percent($percent);
        $rows = [];
        $unchanged = $zero = 0;
        foreach ($this->repo->priceList($customerId) as $p) {
            if ($p['price'] <= 0) { $zero++; continue; }
            $new = round($p['price'] * (100 + $percent) / 100, 2);
            if ($new <= $p['price']) { $unchanged++; continue; }
            $rows[] = ['id' => $p['id_product'], 'name' => $p['name'], 'old' => $p['price'], 'new' => $new, 'available' => $p['available']];
        }
        $last = $this->repo->lastRaises(self::SOURCE, date('Y-m-d H:i:s', strtotime('-1 year')), $customerId)[$customerId] ?? [];
        return ['percent' => $percent, 'rows' => $rows, 'unchanged' => $unchanged, 'zero' => $zero,
            'token' => sha1($customerId . '|' . $percent . '|' . json_encode(array_map(fn($r) => [$r['id'], $r['old'], $r['new']], $rows))),
            'last' => $last ? max($last) : null];
    }

    /** Zapis podglądu. @return array{applied: int, message: string} */
    public function apply(int $customerId, mixed $percent, string $token, ?int $userId): array
    {
        $plan = $this->preview($customerId, $percent);
        if (!$plan['rows']) throw new CustomException('Klient nie ma cen do podniesienia.', 'errors', 422);
        $changed = 'Ceny tego klienta zmieniły się od podglądu (albo ta podwyżka jest już zapisana). Nic więcej nie zapisano. Sprawdź nowy podgląd.';
        if ($token === '' || !hash_equals($plan['token'], $token)) throw new CustomException($changed, 'errors', 409);
        $changes = [];
        foreach ($plan['rows'] as $r) $changes[$r['id']] = ['old' => $r['old'], 'new' => $r['new']];
        $done = count($this->repo->raise($customerId, $changes, self::SOURCE, $userId, false));
        if ($done === 0) throw new CustomException($changed, 'errors', 409);
        $skipped = count($changes) - $done;
        $pct = rtrim(rtrim(number_format($plan['percent'], 2, ',', ''), '0'), ',');
        return ['applied' => $done, 'message' => "Ceny podniesione o {$pct} % : {$done}." . ($skipped ? " Zmienione w międzyczasie, bez podwyżki : {$skipped}." : '')];
    }

    private static function percent(mixed $value): float
    {
        $raw = is_scalar($value) ? str_replace([' ', "\u{00A0}", '%', ','], ['', '', '', '.'], trim((string) $value)) : '';
        if (!is_numeric($raw) || round((float) $raw, 2) <= 0) throw new CustomException('Podaj podwyżkę w procentach, większą od 0, np. 3,5.', 'errors', 422);
        if ((float) $raw > self::MAX_PERCENT) throw new CustomException('Podwyżka najwyżej o ' . (int) self::MAX_PERCENT . ' % na raz : sprawdź wpisaną liczbę.', 'errors', 422);
        return round((float) $raw, 2);
    }
}
