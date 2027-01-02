<?php
declare(strict_types=1);

namespace App\Controllers\Web\Audit;

use App\Core\Web\BaseController;
use App\Core\Web\JsonErrors;
use App\Services\Audit\PalletInvoicingAuditService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kontrola fakturowania palet (Sprzedaż › Faktury i płatności) : czy paleta została zafakturowana,
 * komu i czy nie ma duplikatów. Ekran tylko czyta — widoki migracji 284.
 */
final class PalletInvoicingAuditController extends BaseController
{
    use JsonErrors;

    public function __construct(private PalletInvoicingAuditService $pallets)
    {
    }

    /** GET /audits/pallet-invoicing?status=anomaly|all|NOT_INVOICED|INVOICED|DUPLICATE_INVOICE */
    public function index()
    {
        $this->view('audit/pallet_invoicing', $this->pallets->overview($_GET));
    }

    /** GET /ajax/audits/pallet-invoicing/{idPalet} : faktury WDT jednej palety. */
    public function detail($idPalet)
    {
        try {
            $detail = $this->pallets->detail((int) $idPalet);
            if ($detail['pallet'] === null) {
                return $this->json(['message' => 'Nie znaleziono palety o tym numerze.'], 404);
            }
            return $this->json(['data' => $detail]);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    /** GET /audits/pallet-invoicing/csv : bieżący filtr jako CSV. */
    public function csv()
    {
        try {
            $file = $this->pallets->csv($_GET);
            return new Response($file['content'], 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . $file['name'] . '"',
                'Content-Length' => (string) strlen($file['content']),
            ]);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }
}
