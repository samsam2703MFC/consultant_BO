<?php
declare(strict_types=1);

namespace App\Services\Finances;

use App\Domain\Params\ParamRules;
use App\Repositories\Workshop\ParamRepository;

/**
 * « Po terminie » — jedna reguła na wszystkich ekranach : data proformy + termin płatności klienta (karta klienta),
 * a gdy pusty, parametr « Termin płatności klientów » (liquidity.client_terms_days).
 */
final class PaymentTerms
{
    public const PARAM = 'liquidity.client_terms_days';
    public const DEFAULT = 14;

    public function __construct(private ParamRepository $params)
    {
    }

    public function defaultDays(): int
    {
        $raw = trim($this->params->get(self::PARAM, (string) self::DEFAULT));
        if (!is_numeric($raw)) return self::DEFAULT;
        $v = (int) round((float) $raw);
        [$min, $max] = ParamRules::RANGES[self::PARAM] ?? [0, 365];
        return $v < $min || $v > $max ? self::DEFAULT : $v;
    }

    /** Termin klienta w dniach ($default = defaultDays(), odczytane raz na listę). */
    public static function days(mixed $clientDays, int $default): int
    {
        return $clientDays !== null && $clientDays !== '' ? max(0, (int) $clientDays) : $default;
    }

    /** Termin zapłaty (RRRR-MM-DD) ; null = proforma bez daty. */
    public static function dueDate(mixed $issued, mixed $clientDays, int $default): ?string
    {
        $issued = substr((string) $issued, 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $issued)) return null;
        return date('Y-m-d', strtotime($issued . ' +' . self::days($clientDays, $default) . ' days'));
    }

    /** Dni po terminie (0 = w terminie). */
    public static function daysOver(mixed $issued, mixed $clientDays, int $default, string $today): int
    {
        $due = self::dueDate($issued, $clientDays, $default);
        return $due === null ? 0 : max(0, (int) round((strtotime($today) - strtotime($due)) / 86400));
    }
}
