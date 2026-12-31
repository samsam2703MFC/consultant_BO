<?php
declare(strict_types=1);

namespace App\Core\Web;

/**
 * Stopka railu : kto pracuje na tym stanowisku (konto zalogowane) i jego e-mail. Liczona dopiero przy rysowaniu strony ;
 * błąd bazy (np. przed migracją poczty) nie zatrzymuje strony — zostaje samo nazwisko.
 */
final class RailUser
{
    /** @var (callable(): array)|null */
    public static $mail = null;

    /** @return array{address:?string, tone:string, text:string, signature:bool}|null */
    public static function mail(): ?array
    {
        if (self::$mail === null) return null;
        try {
            return (self::$mail)();
        } catch (\Throwable $e) {
            error_log('[rail-user] ' . get_class($e));
            return null;
        }
    }
}
