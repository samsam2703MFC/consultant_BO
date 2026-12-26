<?php
declare(strict_types=1);
namespace App\Controllers\Web\Shipping;

use App\Core\Web\BaseController;
use App\Services\Document\DifferenceRebuildService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Wysyłki › « Przelicz różnice » (port de ProductionApp 3795081) : recalcule le document de différences d'une
 * expédition depuis ses sources (proformas payées, WDT), en une transaction. Les motifs saisis à la main sont gardés.
 */
final class DifferenceRebuildController extends BaseController
{
    public function __construct(private DifferenceRebuildService $service) {}

    /** POST /ajax/shipments/{id}/difference/rebuild (corps JSON : un formulaire d'un autre site ne peut pas l'envoyer). */
    public function apply($id): JsonResponse
    {
        $request = Request::createFromGlobals();
        if (!str_starts_with((string) $request->headers->get('Content-Type', ''), 'application/json')) {
            return $this->json(['ok' => false, 'message' => 'Nieprawidłowe żądanie.'], 415);
        }
        try {
            $result = $this->service->rebuildForShipment((int) $id);
            return $this->json(['ok' => true, 'data' => $result, 'message' => 'Dokument różnic został przeliczony. Możesz pobrać aktualny PDF.']);
        } catch (\PDOException $e) {
            error_log('Difference rebuild database failure: ' . $e->getCode());
            return $this->json(['ok' => false, 'message' => 'Nie udało się przeliczyć dokumentu. Sprawdź konfigurację bazy i spróbuj ponownie.'], 500);
        } catch (\RuntimeException $e) {
            return $this->json(['ok' => false, 'message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            error_log('Difference rebuild failure: ' . get_class($e));
            return $this->json(['ok' => false, 'message' => 'Nie udało się przeliczyć dokumentu różnic.'], 500);
        }
    }
}
