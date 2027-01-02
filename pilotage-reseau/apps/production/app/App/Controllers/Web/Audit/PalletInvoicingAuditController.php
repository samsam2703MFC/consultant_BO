<?php
declare(strict_types=1);

namespace App\Controllers\Web\Audit;

use App\Core\Web\BaseController;
use App\Core\Web\JsonErrors;
use App\Services\Audit\PalletInvoicingAuditService;
use App\Services\Audit\PalletReportPdfService;
use App\Services\Audit\PalletReportService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kontrola fakturowania palet (Sprzedaż › Faktury i płatności) : czy paleta została zafakturowana,
 * komu i czy nie ma duplikatów. Ekran tylko czyta — widoki migracji 284.
 */
final class PalletInvoicingAuditController extends BaseController
{
    use JsonErrors;

    public function __construct(
        private PalletInvoicingAuditService $pallets,
        private PalletReportService $reports,
        private PalletReportPdfService $reportPdf,
    ) {
    }

    /** GET /audits/pallet-invoicing?status=anomaly|all|NOT_INVOICED|INVOICED|DUPLICATE_INVOICE */
    public function index()
    {
        $this->view('audit/pallet_invoicing', $this->pallets->overview($_GET) + [
            'report_customers' => $this->reports->customers(),
            'report_years' => $this->reports->yearChoices(),
            'report_customer' => (int) ($_GET['id_customer'] ?? 0),
            'report_year' => $this->reports->year($_GET['year'] ?? null),
        ]);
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

    /**
     * GET /audits/pallet-invoicing/report.pdf?id_customer=…&year=RRRR : roczny raport palet jednego klienta,
     * do wysłania mu e-mailem (te same dane widzi ekran).
     */
    public function report()
    {
        try {
            $idCustomer = (int) ($_GET['id_customer'] ?? 0);
            if ($idCustomer <= 0) return $this->json(['message' => 'Wybierz klienta raportu.'], 422);
            $file = $this->reportPdf->generate($idCustomer, $this->reports->year($_GET['year'] ?? null));
            return new Response($file['file_string'], 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . $file['filename'] . '"',
                'Content-Length' => (string) strlen($file['file_string']),
            ]);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    /**
     * GET /audits/pallet-invoicing/report-email?id_customer=…&year=RRRR : ten sam raport, ale e-mailem —
     * przejście do ekranu redakcji wiadomości (szablon « Raport palet », PDF w załączniku).
     */
    public function reportEmail()
    {
        $idCustomer = (int) ($_GET['id_customer'] ?? 0);
        $year = $this->reports->year($_GET['year'] ?? null);
        if ($idCustomer <= 0) {
            header('Location: ' . ROOT . '/audits/pallet-invoicing', true, 302);
            exit;
        }
        header('Location: ' . ROOT . '/communication/compose/pallet-report/' . $idCustomer . '?year=' . $year, true, 302);
        exit;
    }
}
