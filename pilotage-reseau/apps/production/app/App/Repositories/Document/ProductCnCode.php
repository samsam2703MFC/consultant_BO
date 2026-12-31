<?php
declare(strict_types=1);

namespace App\Repositories\Document;

/**
 * Kod CN produktu na nowych dokumentach (WZ, WDT, proforma, CMR) : kod wpisany dla produktu w asystencie « Intrastat miesiąca »
 * (n_intrastat_code), inaczej dotychczasowy kod wspólny. Istniejące dokumenty zachowują swój kod.
 */
final class ProductCnCode
{
    /** Dotychczasowy kod wspólny, gdy produkt nie ma własnego (ostrzeżenie w kontroli przed wysyłką). */
    public const FALLBACK = '19059090';

    /** @param string $productId kolumna SQL z final_product.id (stała w kodzie, nigdy dane użytkownika) */
    public static function sql(string $productId): string
    {
        return "COALESCE((SELECT NULLIF(TRIM(icn.cn_code), '') FROM n_intrastat_code icn WHERE icn.item_kind = 'product' AND icn.item_id = {$productId}), '" . self::FALLBACK . "')";
    }
}
