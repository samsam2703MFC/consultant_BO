<?php
namespace App\Controllers\Web\Communication;

use App\Core\Web\BaseController;
use App\Domain\Params\ParamRules;
use App\Repositories\Workshop\ParamRepository;
use App\Services\Communication\PaymentReminderAutoService;
use App\Services\Document\ProformaPaidService;
use Symfony\Component\HttpFoundation\Request;

/**
 * Przypomnienia płatności (audit 2, P5) : envoi automatique des niveaux 1–2 (paramètre reminders.auto_levels) et
 * « Oznacz jako opłacone » en lot pour les proformas cochées — [462] A-18 : le seul endroit de ce geste, par
 * ProformaPaidService (idempotent, journalisé). Les rappels relus restent dans CommunicationController.
 */
class PaymentReminderController extends BaseController
{
    use \App\Core\Web\JsonErrors;

    public function __construct(private PaymentReminderAutoService $auto, private ParamRepository $params, private ProformaPaidService $paid)
    {
    }

    /** PUT /ajax/communication/payment-reminders/settings {auto_levels: 0|1|2} */
    public function saveSettings()
    {
        try {
            $raw = trim((string) ($this->getJson(Request::createFromGlobals())['auto_levels'] ?? ''));
            if ($error = ParamRules::rangeError('reminders.auto_levels', $raw)) return $this->json(['message' => 'Poziomy automatyczne : ' . $error], 422);
            $id = user('id');
            $this->params->setValue('reminders.auto_levels', $raw, $id ? (int) $id : null);
            $levels = $this->auto->levels();
            $plan = $this->auto->plan();
            return $this->json(['message' => $levels ? 'Wysyłka automatyczna : ' . ($levels === 1 ? 'poziom 1' : 'poziomy 1–2') . ' — przy następnym przebiegu (co 5 min) w kolejce : ' . count($plan) . '.'
                : 'Wysyłka automatyczna wyłączona : wszystkie przypomnienia przygotowujesz ręcznie.', 'levels' => $levels, 'planned' => count($plan)]);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    /** POST /ajax/communication/payment-reminders/paid {ids: [...]} : « Oznacz jako opłacone » dla zaznaczonych proform. */
    public function markPaid()
    {
        try {
            $in = $this->getJson(Request::createFromGlobals());
            $ids = (array) ($in['ids'] ?? []);
            $id = user('id');
            // close_balance : lista pokazała w pytaniu, ile brakuje do pełnej kwoty.
            $r = $this->paid->markPaid($ids, $id ? (int) $id : null, 'payment_reminders', ($in['close_balance'] ?? null) === true);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
        $parts = ['Oznaczono jako opłacone : ' . count($r['paid'])];
        if ($r['already']) $parts[] = 'już opłacone wcześniej : ' . count($r['already']);
        if ($r['failed']) {
            $why = [];
            foreach (array_count_values($r['failed']) as $reason => $n) $why[] = $reason . ' : ' . $n;
            $parts[] = 'nie udało się : ' . count($r['failed']) . ' (' . implode(', ', $why) . ')';
        }
        return $this->json(['message' => implode(' · ', $parts) . '.', 'paid' => count($r['paid']), 'already' => count($r['already']), 'failed' => array_keys($r['failed'])],
            $r['paid'] || $r['already'] ? 200 : 422);
    }
}
