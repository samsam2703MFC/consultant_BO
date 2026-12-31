<?php
namespace App\Controllers\Web\Communication;

use App\Core\Web\BaseController;
use App\Core\Web\JsonErrors;
use App\Services\Communication\SendStatusService;
use Symfony\Component\HttpFoundation\Request;

/**
 * Stan wysyłek : e-maile do klientów, wysyłki do sklepów franczyzy, decyzje reklamacji i e-maile automatyczne — co nie
 * wyszło, co czeka ; « Ponów » jednej pozycji, « Rozwiązane » z powodem.
 */
class SendStatusController extends BaseController
{
    use JsonErrors;

    public function __construct(private SendStatusService $status, private \App\Services\Cron\CronHealthService $cron,
        private \App\Services\Cron\SynchronizationStatusService $sync, private \App\Services\Communication\RestrictedMessages $restricted)
    {
    }

    /** GET /communication/outbox?filter=todo|error|stuck|resolved|all&source=&days= */
    public function index()
    {
        $q = fn(string $k) => is_string($_GET[$k] ?? null) ? $_GET[$k] : null;
        $days = ctype_digit((string) $q('days')) ? (int) $q('days') : null;
        try {
            $jobs = $this->cron->jobs();
        } catch (\Throwable $e) {
            error_log('[send-status] cron : ' . $e->getMessage());
            $jobs = [];
        }
        $this->view('communication/outbox', $this->status->overview($q('filter') ?? 'todo', $q('source'), $days, null, $this->restricted->hiddenFrom($this->userId()))
            + ['collector' => $this->sync->collector(), 'jobs' => $jobs]);
    }

    /** POST /ajax/communication/outbox/{source}/{id}/retry */
    public function retry($source, $id)
    {
        try {
            $r = $this->status->retry((string) $source, (int) $id, $this->userId());
            // Nadal nie można wysłać : błąd, a lista jest już inna (nowy powód).
            return ($r['sent'] ?? true) ? $this->json($r) : $this->json($r + ['reload' => true], 409);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    /** POST /ajax/communication/outbox/shop/{id}/retry-all */
    public function retryShop($id)
    {
        try {
            return $this->json($this->status->retryShop((int) $id, $this->userId()));
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    /** POST /ajax/communication/outbox/{source}/{id}/resolve {reason} */
    public function resolve($source, $id)
    {
        try {
            $reason = (string) ($this->getJson(Request::createFromGlobals())['reason'] ?? '');
            return $this->json($this->status->resolve((string) $source, (int) $id, $reason, $this->userId()));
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
