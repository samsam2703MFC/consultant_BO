<?php
declare(strict_types=1);

namespace App\Controllers\Web\Shipping;

use App\Core\Helpers\GlobalRegistry;
use App\Core\Web\BaseController;
use App\Services\Client\Order\ShipmentMailService;
use App\Services\Shipping\ShipmentDispatchControlService;
use Symfony\Component\HttpFoundation\Request;

/**
 * Wyślij dzień › contrôle des avis par client (lecture seule) et Wysyłki i dokumenty › « Wyślij e-mail WZ » (szkic
 * passé en file, ou e-mail préparé et mis en file s'il n'existe pas encore). Rien n'est envoyé ici : le worker envoie.
 */
final class ShipmentMailController extends BaseController
{
    public function __construct(private ShipmentDispatchControlService $control, private ShipmentMailService $mail,
        private \App\Services\Shipping\ShippingService $shipping)
    {
    }

    /** GET /ajax/shipments/dispatch-control?shipping_date=RRRR-MM-DD&client_ids=1,2 */
    public function control()
    {
        $date = (string) ($_GET['shipping_date'] ?? '');
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        if (!$d || $d->format('Y-m-d') !== $date) return $this->json(['message' => 'Nieprawidłowa data.'], 400);
        $ids = array_slice(array_filter(array_map('intval', explode(',', (string) ($_GET['client_ids'] ?? '')))), 0, 200);
        $out = $this->control->forDay($date, $ids);
        foreach ($out as $id => $row) {
            try { $out[$id] = $row + $this->shipping->obstacles($id, $date); } catch (\Throwable $e) { error_log('[dispatch-control] ' . get_class($e)); }
        }
        return $this->json(['data' => (object) $out]);
    }

    /** POST /ajax/shipments/{id}/shipment-mail (corps JSON : un formulaire d'un autre site ne peut pas l'envoyer). */
    public function send($id)
    {
        $request = Request::createFromGlobals();
        if (!str_starts_with((string) $request->headers->get('Content-Type', ''), 'application/json')) {
            return $this->json(['ok' => false, 'message' => 'Nieprawidłowe żądanie.'], 415);
        }
        $user = GlobalRegistry::get('user');
        $result = $this->mail->forShipment((int) $id, true, $user ? $user->getDisplayName() : null, true);
        if ($result['status'] === 'queued') {
            return $this->json(['ok' => true, 'data' => $result, 'message' => 'E-mail z WZ dodany do kolejki wysyłki (wysyłka w ciągu kilku minut).']);
        }
        return $this->json(['ok' => false, 'data' => $result, 'message' => $result['reason'] ?: 'Nie przygotowano e-maila z WZ.'], 422);
    }
}
