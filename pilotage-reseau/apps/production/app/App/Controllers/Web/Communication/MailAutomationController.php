<?php
namespace App\Controllers\Web\Communication;

use App\Core\Helpers\GlobalRegistry;
use App\Core\Web\BaseController;
use App\Repositories\Workshop\ParamRepository;
use App\Services\Communication\CommunicationEmailDeliveryWorker;
use App\Services\Communication\MailAutomationService;
use Symfony\Component\HttpFoundation\Request;

/** E-mails automatiques (page « Dystrybucja dokumentów ») : adresse de la comptabilité, lancement immédiat, nouvel essai. */
class MailAutomationController extends BaseController
{
    public function __construct(
        private MailAutomationService $automation,
        private CommunicationEmailDeliveryWorker $worker,
        private ParamRepository $params,
    ) {
    }

    public function saveSettings()
    {
        $input = $this->getJson(Request::createFromGlobals());
        $address = trim((string) ($input['accounting_address'] ?? ''));
        $language = (string) ($input['client_language'] ?? 'fr');
        if ($address !== '' && !filter_var($address, FILTER_VALIDATE_EMAIL)) {
            return $this->json(['message' => 'Nieprawidłowy adres biura rachunkowego.'], 422);
        }
        if (!in_array($language, ['fr', 'nl', 'pl', 'en'], true)) {
            return $this->json(['message' => 'Nieprawidłowy język.'], 422);
        }
        $user = GlobalRegistry::get('user');
        $this->params->setValue('mail.accounting_address', $address, null);
        $this->params->setValue('mail.client_default_language', $language, null);
        return $this->json(['message' => 'Zapisano.']);
    }

    /** Traite tout de suite les événements en attente, puis passe la file d'envoi. */
    public function runNow()
    {
        try {
            $dispatch = $this->automation->dispatch();
            $delivery = $this->worker->processDue(50);
            return $this->json(['message' => sprintf('W kolejce: %d, pominięte: %d, błędy: %d. Wysyłka: %d, nieudane: %d.',
                $dispatch['queued'], $dispatch['skipped'], $dispatch['failed'], $delivery['sent'], $delivery['failed']), 'dispatch' => $dispatch, 'delivery' => $delivery]);
        } catch (\Throwable $e) {
            error_log('[mail-automation] ' . $e->getMessage());
            return $this->json(['message' => $e->getMessage()], 500);
        }
    }

    public function retry($id)
    {
        try {
            $r = $this->automation->retry((int) $id);
        } catch (\App\Exceptions\CustomException $e) {
            return $this->json(['message' => $e->getMessage()], $e->getCode() >= 400 && $e->getCode() < 500 ? $e->getCode() : 409);
        }
        return $r['status'] === 'queued' ? $this->json(['message' => 'E-mail jest w kolejce wysyłki.'])
            : $this->json(['message' => 'Nadal nie można wysłać : ' . $r['reason']], 409);
    }
}
