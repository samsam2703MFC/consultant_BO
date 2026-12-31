<?php
declare(strict_types=1);

namespace App\Core\Web;

/**
 * Błąd nieprzewidziany : pełny zapis (klasa, plik, ślad) tylko w logu serwera, pod krótkim numerem ; użytkownik widzi zdanie
 * z tym numerem, żeby administrator znalazł wpis (« [erp-error] NUMER »).
 */
final class ErrorReference
{
    public static function log(\Throwable $e, string $where = ''): string
    {
        $reference = strtoupper(bin2hex(random_bytes(4)));
        // Znak zerowy (nazwa klasy anonimowej) ucinałby wpis.
        error_log(str_replace("\0", ' ', '[erp-error] ' . $reference . ($where !== '' ? ' ' . $where : '') . ' : ' . $e));
        return $reference;
    }

    public static function message(string $reference): string
    {
        return 'Operacja nie powiodła się przez błąd ERP. Sprawdź, czy zmiana jest zapisana, i spróbuj ponownie ; jeśli błąd wróci, podaj administratorowi numer ' . $reference . '.';
    }
}
