<?php
namespace App\Controllers\Web\Finances;

use App\Core\Web\BaseController;
use App\Core\Web\JsonErrors;
use App\Services\Finances\PaymentsDayService;
use Symfony\Component\HttpFoundation\Request;

/** Kreator « Płatności dnia » [230] (makieta 5) : wpłaty proform, przypomnienia, różnice dostaw → zadanie zaliczone. */
class PaymentsDayController extends BaseController
{
    use JsonErrors;

    public function __construct(private PaymentsDayService $payments)
    {
    }

    public function index()
    {
        $this->view('finances/payments_day', ['data' => $this->payments->data(date('Y-m-d'))]);
    }

    public function data()
    {
        try {
            return $this->json(['data' => $this->payments->data(date('Y-m-d'))]);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    /** POST {items: [{id, paid_on, amount, over}], key} : key = klucz wysłania ekranu (ten sam klucz nie zapisze się drugi raz). */
    public function paid()
    {
        try {
            $in = $this->getJson(Request::createFromGlobals()) ?: [];
            $items = $in['items'] ?? [];
            $r = $this->payments->markPaid(is_array($items) ? $items : [], date('Y-m-d'), $this->userId(), is_string($in['key'] ?? null) ? $in['key'] : null);
            $parts = [];
            if ($r['paid'] || !$r['partial']) $parts[] = 'Opłacone : ' . $r['paid'];
            if ($r['partial']) $parts[] = 'Wpłaty częściowe : ' . count($r['partial']) . ' (zostaje ' . number_format(array_sum($r['partial']), 2, ',', ' ') . ' €)';
            if ($r['repeated']) $parts[] = 'już zapisane wcześniej : ' . count($r['repeated']);
            if ($r['failed']) $parts[] = 'nie udało się : ' . count($r['failed']) . ' (' . implode(' ; ', array_unique($r['errors'])) . ')';
            return $this->json(['message' => implode(' · ', $parts) . '.',
                'result' => $r, 'data' => $this->payments->data(date('Y-m-d'))], $r['paid'] || $r['partial'] || $r['repeated'] ? 200 : 422);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    /** POST /ajax/finances/payments-day/payments/{id}/cancel : « Cofnij wpłatę ». */
    public function cancel($id)
    {
        try {
            return $this->json($this->payments->cancelPayment((int) $id, $this->userId()) + ['data' => $this->payments->data(date('Y-m-d'))]);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    public function finish()
    {
        try {
            $r = $this->payments->finish(date('Y-m-d'), $this->userId());
            return $this->json(['message' => 'Zadanie zaliczone : ' . $r['summary'] . '.', 'data' => $this->payments->data(date('Y-m-d'))]);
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
