<?php
declare(strict_types=1);

namespace App\Controllers\Web\Production;

use App\Core\Web\BaseController;
use App\Core\Web\JsonErrors;
use App\Exceptions\CustomException;
use App\Services\Forecast\PeriodStockPlanPdf;
use App\Services\Forecast\PeriodStockPlanService;
use App\Services\Organization\PageAccessService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Produkcja › Plan zapasu na okres : wybór okresu i założeń (GET, nic nie zapisuje), zatwierdzenie (POST), wydruk PDF.
 * Dane : PeriodStockPlanService. Dostęp : jak inne strony /production (klucz « production »).
 */
final class PeriodStockPlanController extends BaseController
{
    use JsonErrors;

    private const PATH = '/production/stock-plan';

    public function __construct(private PeriodStockPlanService $plan, private PeriodStockPlanPdf $printer, private PageAccessService $access)
    {
    }

    public function index()
    {
        try {
            $boot = $this->plan->page($this->query());
        } catch (\Throwable $e) {
            if (!$e instanceof CustomException) error_log('[stock-plan] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            $boot = ['error' => $e instanceof CustomException ? $e->getMessage() : 'Nie udało się policzyć planu.', 'presets' => PeriodStockPlanService::presets(date('Y-m-d'))];
        }
        $this->view('production/stock_plan', ['boot' => json_encode($boot, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)]);
    }

    public function data()
    {
        return $this->respond(fn() => ['data' => $this->plan->page($this->query())]);
    }

    public function approve()
    {
        return $this->respond(fn() => ['message' => 'Plan zatwierdzony.', 'data' => $this->plan->approve($this->getJson(Request::createFromGlobals()), $this->userId())]);
    }

    public function pdf()
    {
        try {
            $file = $this->printer->render($this->plan->page($this->query()));
        } catch (CustomException $e) {
            return new Response($e->getMessage(), (int) $e->getCode() ?: 422, ['Content-Type' => 'text/plain; charset=utf-8']);
        }
        return new Response($file['file_string'], 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $file['filename'] . '"', 'Content-Length' => strlen($file['file_string'])]);
    }

    /** Parametry adresu : from, to, build_from, keep (PeriodStockPlanService::page) i hyp (JSON założeń ; brak = zatwierdzone albo domyślne). */
    private function query(): array
    {
        $q = Request::createFromGlobals()->query->all();
        $out = [];
        foreach (['from', 'to', 'build_from', 'keep'] as $k) if (is_string($q[$k] ?? null) && $q[$k] !== '') $out[$k] = $q[$k];
        if (is_string($q['hyp'] ?? null) && $q['hyp'] !== '') {
            $hyp = json_decode($q['hyp'], true);
            if (!is_array($hyp)) throw new CustomException('Nieprawidłowe założenia planu.', 'errors', 422);
            $out['hyp'] = $hyp;
        }
        return $out;
    }

    private function respond(callable $fn)
    {
        try {
            if (!$this->access->canSee($this->userId(), self::PATH)) throw new CustomException('Brak dostępu do planu zapasu (Produkcja).', 'errors', 403);
            return $this->json($fn());
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    private function userId(): ?int
    {
        $id = user('id');
        return $id ? (int) $id : null;
    }
}
