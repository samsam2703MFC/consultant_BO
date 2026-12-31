<?php
declare(strict_types=1);

namespace App\Services\Workshop\Supply;

/** Faktury zakupowe w kolejności zapisu w KSeF, z punktem wznowienia (« Pobierz nowe z KSeF » niczego nie pomija). */
interface KsefIncrementalSource extends KsefInvoiceSource
{
    /** Środowisko, z którego czyta source (każde ma własny punkt wznowienia). */
    public function environment(): string;

    /**
     * Faktury zapisane na stałe w KSeF od $from (UTC, RRRR-MM-DD GG:MM:SS), od najstarszej. until (UTC) : do tej chwili lista
     * jest pełna ; complete = false : dalsze faktury od « until » w następnym wywołaniu.
     * @return array{invoices:list<array<string,mixed>>, until:string, complete:bool} wiersze jak search() + stored_at (UTC)
     */
    public function storedSince(string $from): array;
}
