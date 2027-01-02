<?php
declare(strict_types=1);

namespace App\Controllers\Web\Shipping;

use App\Core\Web\BaseController;
use App\Services\Shipping\PalletInvoiceService;
use Symfony\Component\HttpFoundation\Response;

/** Palety i faktury : na jakiej fakturze jest każda paleta, na kogo i czy nie dwa razy (tylko odczyt). */
class PalletInvoiceController extends BaseController
{
    public function __construct(private PalletInvoiceService $pallets)
    {
    }

    /** GET /shipments/pallets?period=2026-12|2026&customer=&show=double|none|client|count|check|ok&q=&page=&print=1 */
    public function index()
    {
        $print = ($_GET['print'] ?? '') === '1';
        $this->view('shipping/pallet_invoices', $this->pallets->overview($_GET, null, $print) + ['print' => $print]);
    }

    /** GET /shipments/pallets/csv : te same filtry, wszystkie wiersze. */
    public function csv()
    {
        $f = $this->pallets->csv($_GET);
        return new Response($f['content'], 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="' . $f['name'] . '"',
            'Content-Length' => (string) strlen($f['content'])]);
    }
}
