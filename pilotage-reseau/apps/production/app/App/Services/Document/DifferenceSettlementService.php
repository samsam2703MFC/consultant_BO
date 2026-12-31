<?php
declare(strict_types=1);

namespace App\Services\Document;

use App\Repositories\Shipping\Difference\OrderShippingDifferenceProductRepository;

/**
 * Builds a difference document from immutable paid-proforma snapshots and WDT output.
 * Produits gratuits (commandes « gratis » du WDT) : retirés du facturé, ils ne sont jamais un montant à payer. Seuls les
 * cartons partis en plus du payé peuvent être gratuits : un gratuit resté à l'usine ne crée pas de remboursement.
 * Drugi odjazd dnia bez własnych zamówień : jego produkty liczą się w dokumencie pierwszego (własny dokument bez pozycji).
 * Wpłaty spoza tabeli (część proformy, nadpłata) : n_shipping_difference_settlement.received.
 */
final class DifferenceSettlementService
{
    public function __construct(private OrderShippingDifferenceProductRepository $products)
    {
    }

    /** $alone : bez łączenia z pierwszym odjazdem dnia (nowa wysyłka ; łączy ją DifferenceRebuildService::refresh, który przelicza oba dokumenty). */
    public function storeForWdt(int $differenceId, int $wdtId, bool $alone = false): bool
    {
        $lead = $alone ? null : $this->products->leadDifferenceOfWdt($wdtId);
        if ($lead !== null) {
            $this->products->storeSettlement($differenceId, 0.0, $lead);
            return $this->products->insertSettlementProducts($differenceId, []);
        }
        $this->products->storeSettlement($differenceId, $this->products->getReceivedByWdt($wdtId), null);
        $paid = $this->products->getPaidProformaProductsByWdt($wdtId);
        $shipped = $this->shipped($wdtId);
        $free = $this->products->getFreeQuantitiesByWdt($wdtId);
        $byProduct = [];

        foreach ($paid as $row) {
            $id = (int) $row['id_product'];
            $byProduct[$id] = [
                'id_product' => $id,
                'product_name' => (string) $row['product_name'],
                'quantity_ordered' => $row['quantity_ordered'],
                'price_during_ordering' => $row['price_during_ordering'],
                'ordered_total_amount' => $row['ordered_total_amount'],
                'invoiced_quantity' => '0',
                'price_during_invoicing' => '0.00',
                'invoiced_total_amount' => '0.00',
            ];
        }

        foreach ($shipped as $row) {
            $id = (int) $row['id_product'];
            if (!isset($byProduct[$id])) {
                $byProduct[$id] = [
                    'id_product' => $id,
                    'product_name' => (string) $row['product_name'],
                    'quantity_ordered' => '0',
                    'price_during_ordering' => '0.00',
                    'ordered_total_amount' => '0.00',
                    'invoiced_quantity' => '0',
                    'price_during_invoicing' => '0.00',
                    'invoiced_total_amount' => '0.00',
                ];
            }
            $byProduct[$id]['invoiced_quantity'] = $row['invoiced_quantity'];
            $byProduct[$id]['price_during_invoicing'] = $row['price_during_invoicing'];
            $byProduct[$id]['invoiced_total_amount'] = $row['invoiced_total_amount'];
            $gratis = min($free[$id] ?? 0, max(0, (int) $row['invoiced_quantity'] - (int) $byProduct[$id]['quantity_ordered']));
            if ($gratis > 0) {
                $charged = (int) $row['invoiced_quantity'] - $gratis;
                $byProduct[$id]['invoiced_quantity'] = (string) $charged;
                $byProduct[$id]['invoiced_total_amount'] = number_format((float) $row['invoiced_total_amount'] * $charged / (int) $row['invoiced_quantity'], 2, '.', '');
            }
            if ($byProduct[$id]['product_name'] === '') {
                $byProduct[$id]['product_name'] = (string) $row['product_name'];
            }
        }

        return $this->products->insertSettlementProducts($differenceId, array_values($byProduct));
    }

    /** Produkty tego WDT i drugich odjazdów rozliczanych razem z nim. */
    private function shipped(int $wdtId): array
    {
        $rows = $this->products->getShippedProductsByWdt($wdtId);
        foreach (array_keys($this->products->companionsOfWdt($wdtId)) as $other) {
            foreach ($this->products->getShippedProductsByWdt((int) $other) as $row) {
                $same = array_search((int) $row['id_product'], array_map('intval', array_column($rows, 'id_product')), true);
                if ($same === false) { $rows[] = $row; continue; }
                $quantity = (int) $rows[$same]['invoiced_quantity'] + (int) $row['invoiced_quantity'];
                $total = round((float) $rows[$same]['invoiced_total_amount'] + (float) $row['invoiced_total_amount'], 2);
                $rows[$same]['invoiced_quantity'] = (string) $quantity;
                $rows[$same]['invoiced_total_amount'] = number_format($total, 2, '.', '');
                $rows[$same]['price_during_invoicing'] = number_format($quantity ? $total / $quantity : 0, 4, '.', '');
            }
        }
        return $rows;
    }
}
