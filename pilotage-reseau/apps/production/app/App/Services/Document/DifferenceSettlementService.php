<?php
declare(strict_types=1);

namespace App\Services\Document;

use App\Repositories\Shipping\Difference\OrderShippingDifferenceProductRepository;

/**
 * Builds a difference document from immutable paid-proforma snapshots and WDT output.
 * Produits gratuits (commandes « gratis » du WDT) : retirés du facturé, ils ne sont jamais un montant à payer. Seuls les
 * cartons partis en plus du payé peuvent être gratuits : un gratuit resté à l'usine ne crée pas de remboursement.
 */
final class DifferenceSettlementService
{
    public function __construct(private OrderShippingDifferenceProductRepository $products)
    {
    }

    public function storeForWdt(int $differenceId, int $wdtId): bool
    {
        $paid = $this->products->getPaidProformaProductsByWdt($wdtId);
        $shipped = $this->products->getShippedProductsByWdt($wdtId);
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
}
