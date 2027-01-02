<?php
declare(strict_types=1);

namespace App\Controllers\Web\Shipping;

use App\Core\Web\BaseController;
use App\Services\Shipping\PalletInvoiceService;
use App\Services\Shipping\PalletReportService;
use Symfony\Component\HttpFoundation\Response;

/** Palety i faktury : na jakiej fakturze jest każda paleta, na kogo i czy nie dwa razy (tylko odczyt). */
class PalletInvoiceController extends BaseController
{
    public function __construct(private PalletInvoiceService $pallets, private PalletReportService $report)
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

    /** GET /shipments/pallets/report/{klient}?year=2026 : raport roczny dla klienta, PDF. */
    public function report(int $id)
    {
        $f = $this->report->pdf($id, (int) ($_GET['year'] ?? 0));
        return new Response($f['file_string'], 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="' . $f['filename'] . '"',
            'Content-Length' => (string) strlen($f['file_string'])]);
    }
}
