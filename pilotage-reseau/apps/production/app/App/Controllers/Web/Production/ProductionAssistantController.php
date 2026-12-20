<?php
namespace App\Controllers\Web\Production;

use App\Core\Web\BaseController;
use App\Services\Workshop\Planning\ProductionAssistantService;

/**
 * Asystent produkcji (Kierownik produkcji ; CEO czyta) : tydzień bieżący, produkt po produkcie — produkować czy nie,
 * ile, stan i dlaczego. « Przelicz teraz » ładuje stronę na nowo (odczyt stanu, zamówień i zleceń w toku). Tylko odczyt.
 * Prawo : « production » (prefiks /production, PageAccess).
 */
class ProductionAssistantController extends BaseController
{
    public function __construct(private ProductionAssistantService $assistant)
    {
    }

    public function index()
    {
        $date = isset($_GET['date']) && is_string($_GET['date']) ? $_GET['date'] : null;
        $data = null;
        $error = null;
        try {
            $data = $this->assistant->data($date);
        } catch (\Throwable $e) {
            error_log('[production-assistant] ' . $e);
            $error = 'Nie udało się przeliczyć potrzeb produkcji. Spróbuj « Przelicz teraz » za chwilę.';
        }
        $this->view('production/assistant', ['page' => $data, 'error' => $error, 'decisions' => ProductionAssistantService::DECISIONS]);
    }
}
