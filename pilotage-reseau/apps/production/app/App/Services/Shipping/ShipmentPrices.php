<?php
declare(strict_types=1);

namespace App\Services\Shipping;

use App\Exceptions\CustomException;
use App\Services\Client\PriceList\ExternalPriceListService;

/**
 * Prix des lignes du WDT. Client d'un réseau : cennik de sa boutique. Quand la boutique ne donne pas un prix (injoignable,
 * liste vide, accès incomplet, produit absent ou inactif), rien ne se crée tout seul au prix de la fiche : la personne voit
 * les produits et les prix de la fiche du client, puis les confirme (confirm_stored_prices = produits confirmés).
 */
final class ShipmentPrices
{
    public const UNCONFIRMED = 'SHOP_PRICES_UNCONFIRMED';

    private const REASONS = [
        'unreachable' => 'Nie udało się pobrać cennika sklepu.',
        'access' => 'Klient nie ma poprawnych danych dostępu do sklepu, więc cennika nie można pobrać.',
        'empty' => 'Sklep zwrócił pusty cennik.',
        'missing' => 'Cennik sklepu nie ma ceny wszystkich produktów z palet.',
    ];

    public function __construct(private ExternalPriceListService $priceList)
    {
    }

    /**
     * Cennik de la boutique (appel réseau, jusqu'à 20 s : jamais dans une transaction).
     * @return array{prices: array<int, float>, reason: ?string} reason : null | unreachable | access | empty
     */
    public function fetch(int $customerId, string $date): array
    {
        try {
            $items = $this->priceList->getPriceListForClientByDate($customerId, $date);
        } catch (\Throwable $e) {
            error_log('[shipment-prices] klient ' . $customerId . ' : ' . $e->getMessage());
            return ['prices' => [], 'reason' => in_array($e->getMessage(), ['INVALID_WEBHOOK_URL', 'INVALID_SECRET', 'MISSING_CLIENT_CREDENTIALS'], true) ? 'access' : 'unreachable'];
        }
        // false / [] du service : la boutique n'a pas répondu correctement ; liste reçue mais sans prix utilisable : « empty ».
        if (!$items) return ['prices' => [], 'reason' => 'unreachable'];
        $prices = [];
        foreach ($items as $item) {
            $price = round((float) $item->getPriceNet(), 2);
            if ($item->getIsActive() && $price > 0) $prices[(int) $item->getIdProduct()] = $price;
        }
        return ['prices' => $prices, 'reason' => $prices ? null : 'empty'];
    }

    /**
     * @param list<array> $rows lignes au prix de la fiche (WDTProductRepository::selectForStandardShipping)
     * @param list<int> $confirmed produits dont la personne a confirmé le prix de la fiche
     * @return array{rows: list<array>, source: string, reason: ?string, stored: list<int>}
     */
    public function apply(array $rows, array $fetched, array $confirmed): array
    {
        $stored = [];
        foreach ($rows as &$row) {
            $id = (int) $row['id_product'];
            if (!isset($fetched['prices'][$id])) {
                $stored[$id] = ['id_product' => $id, 'name' => (string) $row['name'], 'price' => (float) $row['price_carton']];
                continue;
            }
            // Ceny netto (HTVA) zaokrąglone do groszy przed mnożeniem ; WDT zawsze 0 % (« 0 WDT », jak w KSeF).
            $price = $fetched['prices'][$id];
            $row = ['price_carton' => $price, 'total_net' => round($price * (int) $row['quantity'], 2), 'total_tva' => 0, 'price_brut' => $price, 'tva_perc' => 0,
                'price_per_piece' => (int) $row['ppc'] > 0 ? round($price / (int) $row['ppc'], 2) : 0] + $row;
        }
        unset($row);
        if (!$stored) return ['rows' => $rows, 'source' => 'shop', 'reason' => null, 'stored' => []];

        $reason = $fetched['reason'] ?? 'missing';
        $without = array_filter($stored, static fn($p) => $p['price'] <= 0);
        if ($without) {
            throw new CustomException(self::REASONS[$reason] . ' W kartotece klienta też brakuje ceny : ' . implode(', ', array_column($without, 'name'))
                . '. Uzupełnij cenę i spróbuj ponownie. Dokumenty nie powstały.', 'errors', 409);
        }
        if (array_diff(array_keys($stored), array_map('intval', $confirmed))) {
            throw new CustomException(self::REASONS[$reason] . ' Dokumenty nie powstały. Spróbuj ponownie albo potwierdź ceny z kartoteki klienta.', 'errors', 409,
                ['code' => self::UNCONFIRMED, 'reason' => $reason, 'products' => array_values($stored)]);
        }
        return ['rows' => $rows, 'source' => 'stored', 'reason' => $reason, 'stored' => array_keys($stored)];
    }
}
