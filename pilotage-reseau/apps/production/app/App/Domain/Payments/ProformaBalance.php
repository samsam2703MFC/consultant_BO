<?php
declare(strict_types=1);

namespace App\Domain\Payments;

/**
 * Saldo proformy : kwota proformy − wpłaty zapisane w Płatnościach dnia (n_proforma_payment, bez cofniętych).
 * Jedna reguła dla Płatności dnia, przypomnień, potwierdzeń wpłat, Płynności i listy zamówień.
 */
final class ProformaBalance
{
    /** Różnica zaokrągleń, przy której proforma jest opłacona w całości. */
    public const TOLERANCE = 0.01;

    /** Suma wpłat proformy (podzapytanie) ; $id = kolumna z numerem proformy, np. « dp.id ». */
    public static function paidSql(string $id): string
    {
        return "(SELECT COALESCE(SUM(pay.amount), 0) FROM n_proforma_payment pay WHERE pay.id_proforma = {$id} AND pay.cancelled_at IS NULL)";
    }

    /**
     * Saldo proformy nieopłaconej. reverted : wpłaty pokrywają całość, a proforma jest nieopłacona, bo ktoś cofnął
     * « opłacona » — cała kwota znów jest do zapłaty (zapisana wpłata zostaje tylko jako historia).
     * @return array{paid: float, balance: float, reverted: bool}
     */
    public static function of(float $total, float $paid): array
    {
        $total = round($total, 2);
        $paid = round($paid, 2);
        if ($paid > 0 && self::covers($total, $paid)) return ['paid' => 0.0, 'balance' => $total, 'reverted' => true];
        return ['paid' => $paid, 'balance' => round($total - $paid, 2), 'reverted' => false];
    }

    /** Nadpłata proformy opłaconej : wpłacone ponad jej kwotę (0 = brak). */
    public static function surplus(float $total, float $paid): float
    {
        $over = round($paid - $total, 2);
        return $over > self::TOLERANCE ? $over : 0.0;
    }

    public static function covers(float $total, float $paid): bool
    {
        return round($total - $paid, 2) <= self::TOLERANCE;
    }
}
