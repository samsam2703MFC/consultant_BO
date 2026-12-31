<?php
namespace App\Controllers\Web\Shipping;


use App\Core\Web\BaseController;
use App\Exceptions\CustomException;
use App\Repositories\Shipping\ShipmentRequestRepository;
use App\Services\Shipping\CartonStockComplaintService;
use App\Services\Shipping\Pallet\PalletDeliveryService;
use App\Services\Shipping\ShippingService;
use Symfony\Component\HttpFoundation\Request;

class ShippingController extends BaseController
{

    public function __construct(
        private ShippingService $shippingService,
        private PalletDeliveryService $palletDeliveryService,
        private CartonStockComplaintService $cartonStockComplaintService,
        private \App\Repositories\Client\Order\OrderRepository $orders,
        private \App\Services\Client\Order\InTransitPusher $inTransit
    )
    {
    }


    public function ajaxGetClients()
    {
        if(isset($_GET['shipping_date'])){
            $resp = $this->palletDeliveryService->getCustomerByShippingDate($_GET['shipping_date']);
        } else {
            $resp = [];
        }

        if (!$resp) {
            // jeżeli coś poszło nie tak, zwracamy JSON z kodem błędu
            return $this->json(['message' => 'Brak danych dla tej wartości'], 404);
        }

        return $this->json($resp);
    }

    public function ajaxGetPendingProducts()
    {
        $clientId     = isset($_GET['client_id'])    ? (int)$_GET['client_id']    : null;
        $shippingDate = isset($_GET['shipping_date']) ? $_GET['shipping_date']     : null;

        if (!$clientId || !$shippingDate) {
            return $this->json(['message' => 'Brak wymaganych parametrów: client_id, shipping_date'], 400);
        }

        $products   = $this->palletDeliveryService->getPendingProductsPreview($shippingDate, $clientId);
        $otherDates = $this->palletDeliveryService->getOtherActiveOrderDatesByCustomer($shippingDate, $clientId);

        return $this->json([
            'products'      => $products,
            'has_pallets'   => count(array_filter($products, fn($p) => (int) $p['quantity_scanned'] > 0)) > 0,
            'all_complete'  => count($products) > 0 && count(array_filter($products, fn($p) => (int)$p['quantity_diff'] !== 0)) === 0,
            'other_dates'   => $otherDates,
            // Zamówienia, które obejmie WDT tego dnia (można odznaczyć te, które nie jadą).
            'day_orders'    => array_map(fn($o) => ['id' => (int) $o['id'], 'cartons' => (float) $o['cartons'], 'freebie' => (int) $o['is_freebie'] === 1,
                'reference' => $o['reference'], 'description' => $o['order_description']], $this->orders->ordersForWdt($clientId, (string) $shippingDate)),
            // Wcześniejsza wysyłka tego dnia : nowe dokumenty obejmą tylko palety, które jeszcze nie wyjechały.
            'shipped_today' => $this->shippingService->shipmentsOfDay($clientId, (string) $shippingDate),
            'open_pallets'  => $this->shippingService->openPallets($clientId, (string) $shippingDate),
            // [442] Zaległe zamówienia klienta (data przed dniem wysyłki, nadal otwarte) : do zamknięcia razem z wysyłką.
            'late_orders'   => array_map(fn($o) => ['id' => (int) $o['id'], 'shipping_date' => $o['shipping_date'], 'cartons' => (float) $o['cartons'],
                'freebie' => (int) $o['is_freebie'] === 1, 'reference' => $o['reference'],
                // Zamówienie sklepu franczyzy : bez dokumentów i informacji dla sklepu nie można go zamknąć.
                'shop' => $this->inTransit->shopOrder($o)], $this->orders->lateOpenOrders($clientId, (string) $shippingDate)),
            // Zamówienia z późniejszą datą : ich towar może już stać na paletach tego dnia (zamówienie przeniesione po spakowaniu).
            'next_orders'   => array_map(fn($o) => ['id' => (int) $o['id'], 'shipping_date' => $o['shipping_date'], 'cartons' => (float) $o['cartons'],
                'freebie' => (int) $o['is_freebie'] === 1, 'reference' => $o['reference']], $this->orders->lateOpenOrders($clientId, (string) $shippingDate, true)),
        ]);
    }



    public function ajaxGetComplaintCustomersByDate()
    {
        $date = isset($_GET['date']) ? $_GET['date'] : date('Y-m-d');
        $resp = $this->cartonStockComplaintService->getCustomerByShippingDate($date);

        if (!$resp) {
            // jeżeli coś poszło nie tak, zwracamy JSON z kodem błędu
            return $this->json(['message' => 'Brak danych dla tej wartości'], 404);
        }

        return $this->json($resp);
    }

    public function ajaxNewShipping()
    {
        $request = Request::createFromGlobals();
        $data    = $this->getJson($request);

        if (empty($data)) {
            return $this->json(['message' => 'Brak danych wejściowych'], 400);
        }

        try {
            $idShippingLog = $this->shippingService->insertNewShipping($data);
        } catch (\Throwable $e) {
            return $this->creationRefused($e);
        }

        return $this->json(['id' => $idShippingLog, 'orders' => $this->shippingService->ordersInShipment((int) $idShippingLog), 'shop_notices' => $this->shippingService->lastShopNotices(),
            'shipment_mail' => $this->shippingService->lastShipmentMail()]);
    }

    public function ajaxNewComplaint()
    {
        $request = Request::createFromGlobals();
        $data    = $this->getJson($request);

        if (empty($data)) {
            return $this->json(['message' => 'Brak danych wejściowych'], 400);
        }

        try {
            return $this->json(['id' => $this->shippingService->insertNewComplaint($data)]);
        } catch (\Throwable $e) {
            return $this->creationRefused($e);
        }
    }

    /** GET /ajax/shipments/request-state : po utracie połączenia — czy dokumenty powstały (tylko odczyt). */
    public function ajaxRequestState()
    {
        $kind = ($_GET['kind'] ?? '') === ShipmentRequestRepository::RETURN ? ShipmentRequestRepository::RETURN : ShipmentRequestRepository::SHIPMENT;
        try {
            return $this->json(['data' => $this->shippingService->requestState($kind, $_GET['client_id'] ?? 0, $_GET['shipping_date'] ?? '', $_GET['request_key'] ?? '')]);
        } catch (\Throwable $e) {
            return $this->creationRefused($e);
        }
    }

    /**
     * Odmowa (4xx) : zdanie dla osoby, ewentualnie z kodem i danymi (ceny do potwierdzenia). Reszta : szczegóły tylko w
     * dzienniku serwera, nigdy tekst błędu bazy ; transakcja jest wycofana, więc nic nie powstało.
     */
    private function creationRefused(\Throwable $e)
    {
        if ($e instanceof CustomException && $e->getCode() >= 400 && $e->getCode() < 500) return $this->json(['message' => $e->getMessage()] + $e->getErrors(), $e->getCode());
        error_log('[shipping] ' . get_class($e) . ' ' . $e->getMessage());
        return $this->json(['message' => 'Błąd zapisu na serwerze' . (preg_match('/^[A-Z_]+$/D', $e->getMessage()) ? ' (' . $e->getMessage() . ')' : '') . '. Dokumenty nie powstały. Spróbuj ponownie ; jeśli to się powtórzy, zgłoś to administratorowi.'], 500);
    }
}
