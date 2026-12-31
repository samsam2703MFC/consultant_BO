<?php

namespace App\Controllers\Web\Client\Order;

use App\Domain\Client\Order\CustomerOrderStatus;
use App\Exceptions\CustomException;

use App\Core\Route;
use App\Core\Web\BaseController;
use App\Services\Client\ClientService;
use App\Services\Client\Order\OrderCollectorService;
use App\Services\Client\Order\OrderCreationService;
use App\Services\Client\Order\OrderSupplementPusherService;
use App\Services\Client\Order\OrderService;
use App\Services\Client\Order\OrderTimelineService;
use App\Services\Document\ProformaService;
use App\Services\Client\PriceList\ExternalPriceListService;
use App\Services\Finances\ClientProductPriceService;
use App\Services\Product\ProductService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class OrderController extends BaseController
{


    public function __construct(
        private OrderService   $orderService,
        private ClientService  $clientService,
        private ProductService $productService,
        private OrderCollectorService $orderCollectorService,
        private ClientProductPriceService $clientProductPriceService,
        private ExternalPriceListService $externalPriceListService,
        private OrderSupplementPusherService $supplementPusherService,
        private OrderTimelineService $orderTimelineService,
        private OrderCreationService $creation,
        private \App\Services\Shipping\ShippingIssueService $shippingIssues,
        private \App\Services\Client\Order\OrderPaymentService $payments,
        private \App\Services\Organization\PageAccessService $access,
        private \App\Services\Logistics\LogisticsService $logistics,
        private \App\Repositories\Complaint\ComplaintRepository $complaints,
        private \App\Services\Client\Order\ShipmentSyncRuns $shipmentRuns,
        private \App\Services\Client\Order\OrderFulfilmentService $fulfilment,
        private \App\Services\Client\Order\ShipmentStatusPullService $shipmentStatuses,
        private \App\Services\Client\CollectorSynchronizationService $synchronization,
        private \App\Services\Cron\SynchronizationStatusService $syncStatus
    )
    {
    }

    public function overview()
    {

        $this->loadOrdersFromFranchisee();
        $pending = $this->orderService->getPending();

        // Zamówienia podzielone : « Część X / Y » z liczbą wszystkich części (getPending), także tych już wysłanych.
        $batchCounts = array_column(array_filter($pending, static fn($o) => !empty($o['order_batch_key'])), 'batch_total', 'order_batch_key');

        // [315] Trasa klienta w dniu wysyłki (jak w « Dzień wysyłki ») : sumy na trasę pod nagłówkiem dnia, zamówienia dnia według tras.
        $byDate = [];
        foreach ($pending as $order) $byDate[(string) $order['expected_shipping_date']][] = (int) $order['id_customer'];
        $tourOf = [];
        foreach ($byDate as $date => $ids) {
            try {
                $tourOf[$date] = $this->logistics->tourNames((string) $date, $ids);
            } catch (\Throwable $e) {
                error_log('[orders-tours] ' . $e->getMessage());
                $tourOf[$date] = [];
            }
        }
        foreach ($pending as $i => &$order) {
            $order['tour'] = $tourOf[(string) $order['expected_shipping_date']][(int) $order['id_customer']]['name'] ?? null;
            $order['_pos'] = $i;
        }
        unset($order);
        usort($pending, fn($a, $b) => [(string) $a['expected_shipping_date'], $a['tour'] === null, (string) $a['tour'], $a['_pos']]
            <=> [(string) $b['expected_shipping_date'], $b['tour'] === null, (string) $b['tour'], $b['_pos']]);

        $data['pending']     = $pending;
        $data['batchCounts'] = $batchCounts;
        // [312] Wartości zamówień : tylko profil Finanse i CEO ; ostatnie przypomnienie o płatności (e-mail / SMS).
        $uid = user('id') ? (int) user('id') : null;
        $data['showValues'] = $this->access->seesOrderValues($uid);
        $data['lastReminders'] = $this->payments->lastReminders(array_column($pending, 'id_proforma'));
        // [462] A-18 : kolumna « Płatność » = stan + link do Przypomnień płatności (jedyne miejsce « Oznacz jako opłacone »).
        // Kto nie widzi Przypomnień (np. Kierownik produkcji), zachowuje dawny przełącznik i « Wyślij ponownie ».
        $data['paymentStates'] = $this->payments->paymentStates(array_column($pending, 'id_proforma'));
        $data['remindersPage'] = \App\Core\Web\PageAccess::visible('/communication/payment-reminders');
        $data['orderStatusCodes'] = [
            'in_transit' => CustomerOrderStatus::IN_TRANSIT,
            'archived' => CustomerOrderStatus::ARCHIVED,
        ];
        $data['collector'] = $this->syncStatus->collector();
        $data['order_notice'] = $_SESSION['order_notice'] ?? null;
        $data['order_notice_link'] = $_SESSION['order_notice_link'] ?? null;
        unset($_SESSION['order_notice'], $_SESSION['order_notice_link']);
        $this->view("client/order/overview", $data);
    }

    public function archive()
    {
        $filters = [
            'client_id' => $_GET['client_id'] ?? '',
            'date_from' => $_GET['date_from'] ?? '',
            'date_to' => $_GET['date_to'] ?? '',
            'document' => $_GET['document'] ?? '',
            // ?shipment= : une livraison (lien depuis une réclamation de palette).
            'shipment' => preg_match('/^[1-9][0-9]{0,63}$/D', (string) ($_GET['shipment'] ?? '')) ? (string) $_GET['shipment'] : '',
            'sort' => $_GET['sort'] ?? 'shipping_date',
            'direction' => $_GET['direction'] ?? 'desc',
        ];
        $orders = $this->orderService->getArchived($filters);
        $groups = [];
        foreach ($orders as $order) {
            // Livraison groupée (une clé pour plusieurs commandes), sinon WDT, sinon la commande seule.
            $key = !empty($order['shipment_key']) ? 'shipment-' . $order['shipment_key']
                : (!empty($order['id_wdt']) ? 'wdt-' . $order['id_wdt'] : 'order-' . $order['id']);
            if (!isset($groups[$key])) {
                $groups[$key] = ['wdt_id' => $order['id_wdt'], 'orders' => [], 'weight' => 0];
            }
            $groups[$key]['orders'][] = $order;
            $groups[$key]['weight'] += (float) ($order['total_sum_kg'] ?? 0);
        }
        $data['filters'] = $filters;
        $data['groups'] = array_values($groups);
        $data['clients'] = $this->orderService->getClientsWithOrders();
        // Statuts lus chez les boutiques (Bin/shipments_retry.php --statuses, toutes les heures).
        $data['shipmentLabels'] = CustomerOrderStatus::FRANCHISE;
        $data['shipmentLimit'] = \App\Services\Client\Order\ShipmentStatusPullService::LATEST_LIMIT;
        $data['lastStatusCheck'] = $this->orderService->lastFranchiseCheck();
        $data['shipmentRuns'] = $this->shipmentRuns->summary();
        // Réclamations de livraison (palettes) des livraisons affichées ; une erreur n'empêche pas l'archive.
        try {
            $data['deliveryClaims'] = $this->complaints->deliveryClaims(array_filter(array_map(fn($g) => $g['orders'][0]['shipment_key'] ?? null, $data['groups'])));
        } catch (\Throwable $e) {
            error_log('[archive] delivery claims unavailable');
            $data['deliveryClaims'] = [];
        }
        $this->view("client/order/archive", $data);
    }
    private function loadOrdersFromFranchisee()
    {
//        $options = array(
//            'http' => array(
//                'method' => "GET",
//                'header' => ["auth: cHJvZHVjdGlvbjoxMjM=",
//                    "User-Type: Production"]
//            )
//        );
//
//        $context = stream_context_create($options);
//        $lastInsertedOrderId = $this->orderService->getLastInsertedIdOfOrderFromCollector();
//
//        $api_url = APIPREFIXE . "SLFoodOrderCollector/getDataFromCollector/{$lastInsertedOrderId[0]['lastInsertedOrder']}";
//
//        $json_data = file_get_contents($api_url, false, $context);
//        $convertedToArrObj = json_decode(json_encode(json_decode($json_data)), true);
//
//        $this->orderService->insertNewOrderFromCollector($convertedToArrObj);
    }

//    public function newOrder()
//    {
//        $data['customers'] = $this->clientService->getAll();
//
//        // Load price_list for the first client by default
//        // Or for pre-selected client from POST
//        $selectedClientId = $_POST['id_customer'] ?? null;
//
//        // If no client selected yet, use first from list
//        if (empty($selectedClientId) && !empty($data['customers'])) {
//            $selectedClientId = $data['customers'][0]['id'];
//        }
//
//        // Load price list for selected client
//        $data['price_list'] = [];
//        if (!empty($selectedClientId)) {
//            $client = $this->clientService->getById($selectedClientId);
//            if (!empty($client)) {
//                if (!is_null($client['franchisee_uid'])) {
//                    $data['price_list'] = $this->externalPriceListService->getActiveByClient($client['id']);
//                } else {
//                    $data['price_list'] = $this->clientProductPriceService->getActiveByClient($client['id']);
//                }
//            }
//        }
//
//        if ($_SERVER['REQUEST_METHOD'] == "POST") {
//            if ($this->orderService->validate($_POST)) {
//                if (empty($_POST['order_description'])) $_POST['order_description'] = "";
//
//
//                $this->handleAction(function () {
//                    $this->orderService->insertNewOrder($_POST);
//                    header('Location: ' . ROOT . '/client-orders');
//                    exit;
//                }, default: false);
//
//            } else {
//                $oldData = $this->getOldDataFromPostRequest($data);
//                $data = array_merge($data, $oldData);
//            }
//        }
//
//        $this->view("client/order/new", $data);
//    }

    /** Kreator « Nowe zamówienie », krok 1 : klient, typ (standardowe, domówienie, gratis), data i komentarz. */
    public function newOrderWizard()
    {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            try {
                header('Location: ' . $this->creation->productsUrl($_POST));
                exit;
            } catch (CustomException $e) {
                $this->errors[] = $e->getMessage();
            }
        }
        $this->view('client/order/wizard_start', $this->creation->start());
    }

    private const INCOMPLETE_ORDER = 'Zamówienie nie zostało zapisane : wybierz datę wysyłki i dodaj przynajmniej jeden produkt, z liczbą kartonów większą od zera.';

    /** Jednorazowy numer formularza : ten sam formularz wysłany drugi raz (podwójne kliknięcie, « wstecz ») nie zapisuje się ponownie. */
    private function formToken(): string
    {
        $token = $_POST['form_token'] ?? '';
        return is_string($token) && preg_match('/^[0-9a-f]{32}$/D', $token) ? $token : bin2hex(random_bytes(16));
    }

    /** Zamówienie zapisane już tym formularzem, albo null ; « same » : te same dane (podwójne kliknięcie), nie poprawiony formularz. @return ?array{id:int, same:bool} */
    private function savedForm(): ?array
    {
        $token = $_POST['form_token'] ?? '';
        $saved = is_string($token) ? ($_SESSION['order_forms'][$token] ?? null) : null;
        return $saved ? ['id' => $saved['id'], 'same' => $saved['hash'] === self::formHash()] : null;
    }

    private static function formHash(): string
    {
        return md5(serialize(array_diff_key($_POST, ['form_token' => 1])));
    }

    private function rememberForm(int $orderId, string $hash, ?string $version = null): void
    {
        $token = $_POST['form_token'] ?? '';
        if (is_string($token) && $token !== '') $_SESSION['order_forms'] = array_slice([$token => ['id' => $orderId, 'hash' => $hash, 'version' => $version]] + ($_SESSION['order_forms'] ?? []), 0, 20, true);
    }

    /** Przekierowanie po zapisie (chronione : zastępowane w testach). */
    protected function redirect(string $path): never
    {
        header('Location: ' . ROOT . $path);
        exit;
    }

    /** Domówienie do sklepu ; nieudane nie cofa zamówienia. @return list<string> problemy do pokazania */
    private function pushSupplement(int $orderId): array
    {
        try {
            if ($this->supplementPusherService->push($orderId)) return [];
        } catch (\Throwable $e) {
            error_log('[supplement] order=' . $orderId . ' ' . $e->getMessage());
        }
        return ['Domówienie #' . $orderId . ' nie dotarło do sklepu. ERP ponawia próby przez dwa dni (gdy wysyłki automatyczne są włączone) ; od razu : « Wyślij domówienie ponownie » na liście zamówień albo « Ponów » w Stanie wysyłek.'];
    }

    #[Route('GET', '/clients/{id:\d+}/orders/create')]
    public function createOrderForClient($id)
    {
        $data['client'] = $this->clientService->getById($id);
        $data['prefill'] = $this->creation->prefill($_GET);
        // P7 : domówienie pré-remplie depuis un écart d'expédition (dosłanie, ponowna dostawa), à relire avant l'enregistrement.
        $issueId = (int) ($_POST['shipping_issue_id'] ?? $_GET['issue'] ?? 0);
        if ($issueId > 0 && $_SERVER['REQUEST_METHOD'] !== 'POST') {
            try {
                $fromIssue = $this->shippingIssues->supplementPrefill($issueId);
                if ($fromIssue['customer'] !== (int) $id) throw new CustomException('Sprawa dotyczy innego klienta.', 'errors', 422);
                $data['prefill'] = ['wizard' => false, 'apply' => true, 'order_type' => 'SUPPLEMENT', 'is_freebie' => true, 'date' => date('Y-m-d', strtotime('+1 day')),
                    'note' => $fromIssue['note'], 'issue' => $issueId, 'parent_order_id' => $fromIssue['parent_order_id']];
                $data['old_products'] = $fromIssue['products'];
            } catch (\Throwable $e) {
                $this->errors[] = $e->getMessage();
                $issueId = 0;
            }
        }

        $data['client_type'] = "standard";
        if(!is_null($data['client']['franchisee_uid'])){
            $data['client_type'] = "franchisee";
            try {
                $data['price_list'] = $this->externalPriceListService->getActiveByClient($data['client']['id']);
            } catch (CustomException $e) {
                // Bez połączenia z systemem franczyzy (np. kopia testowa bez danych dostępowych) zamówienie
                // ma się otworzyć: cennik zostaje pusty, a użytkownik widzi dlaczego.
                $data['price_list'] = [];
                $this->errors[] = self::priceListDown($e->getMessage());
            }
        } else {
            $data['price_list'] = $this->clientProductPriceService->getActiveByClient($data['client']['id']);
        }
        $zeroPrice = $this->zeroPriceError($data['price_list']);



        if ($_SERVER['REQUEST_METHOD'] == "POST") {

            if ($this->orderService->validate($_POST)) {
                $saved = $this->savedForm();
                if ($saved && $saved['same']) $this->redirect('/client-orders/' . $saved['id'] . '/edit');
                $hash = self::formHash();
                if (empty($_POST['order_description'])) $_POST['order_description'] = "";
                try {
                    if ($saved) throw new \DomainException('Ten formularz zapisał już zamówienie #' . $saved['id'] . '. Aby je zmienić, otwórz je na liście zamówień. Jeśli to ma być nowe zamówienie, zapisz jeszcze raz.');
                    $newOrderId = (int) $this->orderService->insertNewOrder($_POST);
                    $this->rememberForm($newOrderId, $hash);
                } catch (\Throwable $e) {
                    error_log('[order-create] ' . $e->getMessage());
                    $newOrderId = 0;
                    $this->errors[] = $saved ? $e->getMessage() : 'Zamówienie nie zostało zapisane. Sprawdź produkty, ilości i ceny, i spróbuj ponownie.';
                    if ($saved) unset($_POST['form_token']);
                    $data = array_merge($data, $this->getOldDataFromPostRequest($data));
                }
                if ($newOrderId > 0) {
                    // Zamówienie jest zapisane : dalszy krok, który się nie uda, jest pokazany na zamówieniu, nie ukryty.
                    $problems = [];
                    if ($issueId > 0) {
                        try {
                            $this->shippingIssues->linkOrder($issueId, $newOrderId);
                        } catch (\Throwable $e) {
                            error_log('[order-create] issue ' . $issueId . ' : ' . $e->getMessage());
                            $problems[] = 'Nie udało się powiązać zamówienia ze sprawą różnicy #' . $issueId . '.';
                        }
                    }
                    if (($_POST['order_type'] ?? '') === 'SUPPLEMENT') $problems = array_merge($problems, $this->pushSupplement($newOrderId));
                    // Kreator : proforma od razu, potem zamówienie (krok 3 i 4 : podgląd, wysyłka), nie lista.
                    $created = $this->creation->afterCreate($newOrderId);
                    $created['problems'] = array_merge($problems, $created['problems']);
                    $_SESSION['order_created'] = $created;
                    $this->redirect('/client-orders/' . $newOrderId . '/edit');
                }

            } else {
                if (!$zeroPrice || !$this->orderService->validate(['confirm_zero' => 1] + $_POST)) $this->errors[] = self::INCOMPLETE_ORDER;
                $oldData = $this->getOldDataFromPostRequest($data);
                $data = array_merge($data, $oldData);
            }
        }

        $data['form_token'] = $this->formToken();
        $this->view("client/order/new", $data);
    }

    public function editOrder($id)
    {
        $row = $this->orderService->getById($id);
        if (!$row) {
            http_response_code(404);
            $this->view('client/order/edit', ['row' => null]);
            return;
        }
        $data['row'] = $row;
        // Zamknięte zamówienie : strona do odczytu (oś, pozycje, historia), zapis odrzucony z powodem.
        $data['edit_block'] = OrderService::editBlock($row);
        $data['can_restore'] = $this->fulfilment->restoreBlock($row) === null;
        $data['can_complete'] = $this->fulfilment->completeBlock($row) === null;
        $data['can_delete'] = $this->orderService->deleteBlock($row) === null;

        $data['client'] = $this->clientService->getById($data['row']['id_customer']);
//        $data['final_products'] = $this->productService->getAll();

        $data['row_products'] = $this->orderService->getProducts($id);
        $data['proforma_context'] = $this->orderService->getProformaContext($data['row'], $data['row_products']);
        $data['timeline'] = $this->orderTimelineService->forOrder((int) $id);
        if (($_SESSION['order_created']['id'] ?? null) === (int) $id) {
            $data['created'] = $_SESSION['order_created'] + $this->creation->sending((int) $data['row']['id_customer'], $_SESSION['order_created']['proforma_id']);
            unset($_SESSION['order_created']);
        }
        $data['client_type'] = !is_null($data['client']['franchisee_uid']) ? 'franchisee' : 'standard';
        // Klient ze sklepem, zamówienie bez numeru sklepu (wpisane ręcznie, domówienie) : jego wysyłka nie trafia do sklepu (InTransitPusher).
        $data['shop_not_told'] = !empty($data['client']['franchisee_uid']) && trim((string) ($row['reference'] ?? '')) === ''
            && in_array((int) $row['status'], [CustomerOrderStatus::PENDING, CustomerOrderStatus::IN_TRANSIT], true);
        if ($data['edit_block'] !== null) {
            $data['price_list'] = [];
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                http_response_code(409);
                $this->errors[] = 'Zmiany nie zostały zapisane.';
            }
            $this->view('client/order/edit', $data);
            return;
        }
        if ($data['client_type'] === 'franchisee') {
            try {
                $data['price_list'] = $this->externalPriceListService->getActiveByClient($data['client']['id']);
            } catch (CustomException $e) {
                // Bez połączenia z systemem franczyzy (np. kopia testowa bez danych dostępowych) zamówienie
                // ma się otworzyć: cennik zostaje pusty, a użytkownik widzi dlaczego.
                $data['price_list'] = [];
                $this->errors[] = self::priceListDown($e->getMessage());
            }
        } else {
            $data['price_list'] = $this->clientProductPriceService->getActiveByClient($data['client']['id']);
        }
        $zeroPrice = $this->zeroPriceError($data['price_list']);

        if ($_SERVER['REQUEST_METHOD'] == "POST") {
            if ($this->savedForm()['same'] ?? false) $this->redirect('/client-orders');
            $hash = self::formHash();
            if ($this->orderService->validate($_POST)) {
                $postData = $_POST;
                $postData['id_customer'] = $data['client']['id'];
                // Ten sam formularz zapisany już raz (powrót w przeglądarce) : porównanie z własnym zapisem, nie z pierwszym otwarciem.
                $own = $_SESSION['order_forms'][$this->formToken()]['version'] ?? null;
                if ($own !== null) $postData['order_version'] = $own;

                try {
                    $result = $this->orderService->updateOrderWithProducts($id, $postData);
                    $this->rememberForm((int) $id, $hash, $this->orderService->currentEditVersion((int) $id));
                } catch (\Throwable $e) {
                    $result = null;
                    $code = $e instanceof CustomException ? (int) $e->getCode() : 500;
                    $data['stale'] = $e->getMessage() === OrderService::STALE_EDIT;
                    http_response_code($code >= 400 && $code < 600 ? $code : 500);
                    $this->errors[] = 'Zmiany nie zostały zapisane. ' . match (true) {
                        $e->getMessage() === 'SUPPLEMENT_REQUIRES_POSITIVE_CHANGE' => 'Domówienie wymaga nowego produktu albo większej ilości.',
                        $e instanceof CustomException && !preg_match('/^[A-Z][A-Z0-9_]+(:|$)/', $e->getMessage()) => $e->getMessage(),
                        default => 'Sprawdź produkty, ilości i ceny, i spróbuj ponownie.',
                    };
                    error_log('[order-edit] ' . (int) $id . ' : ' . $e->getMessage());
                    $data = array_merge($data, ['row_products' => []], $this->getOldDataFromPostRequest($data));
                }

                if ($result) {
                    $problems = [];
                    if (($data['row']['order_type'] ?? '') === 'SUPPLEMENT') {
                        $problems = $this->pushSupplement((int) $id);
                    }
                    if (!empty($result['supplement_id'])) {
                        $problems = array_merge($problems, $this->pushSupplement((int) $result['supplement_id']));
                    }
                    // [340] Nieopłacona proforma ze wszystkimi pozycjami zamówienia (nowa, gdy zamówienie się zmieniło).
                    try {
                        $new = $this->orderService->refreshUnpaidProformaIfStale((int) $id);
                        if ($new !== null) {
                            array_unshift($problems, "Proforma zaktualizowana do zamówienia #" . (int) $id . " : nowa proforma {$new['number']} (poprzednia anulowana)." . ($new['surplus'] > 0 ? ' ' . \App\Services\Document\ProformaPaidService::surplusText($new['surplus']) : ''));
                            // [344] Od razu : wyślij nową proformę klientowi.
                            $_SESSION['order_notice_link'] = ['label' => 'Wyślij nową proformę klientowi', 'url' => '/communication/compose/proforma/' . (int) $new['id']];
                        }
                    } catch (\Throwable $e) {
                        $problems[] = "Zamówienie #" . (int) $id . " zapisane, ale proforma nie została zaktualizowana : " . ProformaService::reasonText($e) . " Użyj « Wygeneruj nową proformę » na liście zamówień.";
                    }
                    if ($left = $this->orderService->palletsLeftBehind($row, (string) ($postData['expected_shipping_date'] ?? ''))) $problems[] = $left;
                    if ($problems) $_SESSION['order_notice'] = implode(' ', $problems);
                    $this->redirect('/client-orders');
                }
            } else {
                if (!$zeroPrice || !$this->orderService->validate(['confirm_zero' => 1] + $_POST)) $this->errors[] = self::INCOMPLETE_ORDER;
                $data = array_merge($data, ['row_products' => []], $this->getOldDataFromPostRequest($data));
            }
        }

        $data['form_token'] = $this->formToken();
        // Po odmowie formularz zachowuje wersję, na której pracował użytkownik.
        $data['order_version'] = is_string($_POST['order_version'] ?? null) ? $_POST['order_version'] : $this->orderService->currentEditVersion((int) $id);
        $this->view("client/order/edit", $data);
    }

    public function deleteOrder($id)
    {
        $data['row'] = $this->orderService->getById($id);
        if (!$data['row']) http_response_code(404);
        else $data['delete_block'] = $this->orderService->deleteBlock($data['row']);
        if ($data['row'] && $_SERVER['REQUEST_METHOD'] == "POST") {
            try {
                $this->orderService->delete((int) $id);
                $_SESSION['order_notice'] = 'Zamówienie #' . (int) $id . ' zostało usunięte.' . (!empty($data['row']['id_proforma']) ? ' Jego nieopłacona proforma jest anulowana.' : '');
            } catch (\Throwable $e) {
                $code = $e instanceof CustomException ? (int) $e->getCode() : 500;
                http_response_code($code >= 400 && $code < 600 ? $code : 500);
                error_log('[order-delete] ' . (int) $id . ' : ' . $e->getMessage());
                $data['delete_block'] = $e instanceof CustomException && !preg_match('/^[A-Z][A-Z0-9_]+(:|$)/', $e->getMessage())
                    ? $e->getMessage() : 'Nie udało się usunąć zamówienia. Spróbuj ponownie.';
                $this->view('client/order/delete', $data);
                return;
            }
            $this->redirect('/client-orders');
        }

        $this->view("client/order/delete", $data);
    }

    /** POST /ajax/client-orders/{id}/restore : « Przywróć do realizacji » (zarchiwizowane bez wysyłki albo oznaczone omyłkowo jako wysłane). */
    public function ajaxRestoreOrder($id)
    {
        try {
            $result = $this->fulfilment->restore((int) $id, 'Przywrócone do realizacji');
            return $this->json(['ok' => true, 'id_proforma' => $result['id_proforma'], 'message' => 'Zamówienie #' . (int) $id . ' wróciło do oczekujących.'
                . ($result['id_proforma'] ? ' Wystawiono nową proformę : wyślij ją klientowi.' : '')]);
        } catch (\Throwable $e) {
            if ($e instanceof CustomException && $e->getMessage() === 'MISSING_CLIENT_TAX_NUMBER') return $this->json(['ok' => false, 'message' => ProformaService::reasonText($e)], 422);
            return $this->shipmentError($e, (int) $id);
        }
    }

    /** POST /ajax/client-orders/{id}/delivered : « Dostarczone » dla zamówienia, które wyjechało bez WDT. */
    public function ajaxCompleteOrder($id)
    {
        try {
            $this->fulfilment->completeWithoutWdt((int) $id, 'Dostarczone (potwierdzone w biurze)');
            return $this->json(['ok' => true, 'message' => 'Zamówienie #' . (int) $id . ' zrealizowane.']);
        } catch (\Throwable $e) {
            return $this->shipmentError($e, (int) $id);
        }
    }

    /** Cennik sklepu nieodczytany : zdanie bez kodu technicznego (kod jest w dzienniku serwera, ExternalPriceListService). */
    private static function priceListDown(string $code): string
    {
        return (in_array($code, ['INVALID_WEBHOOK_URL', 'INVALID_SECRET', 'MISSING_CLIENT_CREDENTIALS', 'CLIENT_NOT_INTEGRATED'], true)
            ? 'Brak danych połączenia ze sklepem w karcie klienta.' : 'Sklep nie odpowiada, spróbuj za kilka minut.')
            . ' Bez jego cennika nie można dodać produktów do zamówienia.';
    }

    /** Cena 0 poza zamówieniem darmowym : powód odmowy z nazwami produktów (przeglądarka pyta już przed wysłaniem). */
    private function zeroPriceError(array $priceList): bool
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !empty($_POST['confirm_zero'])) return false;
        $ids = OrderService::zeroPriceProducts($_POST);
        if (!$ids) return false;
        $names = [];
        foreach ($priceList as $item) if (in_array((int) $item->getIdProduct(), $ids, true)) $names[] = (string) $item->getProductName();
        $this->errors[] = 'Cena 0 : ' . implode(', ', $names ?: array_map(fn($id) => '#' . $id, $ids))
            . '. Zapisz ponownie i potwierdź cenę 0, zaznacz zamówienie darmowe albo wpisz cenę w cenniku klienta.';
        return true;
    }

    private function getOldDataFromPostRequest($data)
    {
        $newData = [];
        if (!empty($_POST['products'])) {
            $newData['old_products'] = [];

            // Convert products array to format expected by view
            foreach ($_POST['products'] as $product) {
                $id_product = $product['id_product'];

                // Find product details from price_list
                $productDetails = null;
                if (!empty($data['price_list'])) {
                    foreach ($data['price_list'] as $item) {
                        $itemId = is_object($item) ? $item->getIdProduct() : $item['id_product'];
                        if ($itemId == $id_product) {
                            $productDetails = $item;
                            break;
                        }
                    }
                }

                if (!$productDetails) {
                    // Produkt spoza dzisiejszego cennika : linia zostaje na stronie, nigdy nie znika po cichu.
                    $names = array_column($data['row_products'] ?? [], 'name', 'id_product');
                    $newData['old_products'][] = ['id_product' => (int) $id_product, 'product_name' => $names[$id_product] ?? 'Produkt #' . (int) $id_product,
                        'quantity_carton' => $product['quantity'] ?? '', 'price_net' => (float) ($product['price'] ?? 0)];
                } else {
                    $newData['old_products'][] = [
                        'id_product' => $id_product,
                        'product_name' => is_object($productDetails) ? $productDetails->getProductName() : $productDetails['product_name'],
                        'quantity_carton' => $product['quantity'],
                        'price_net' => $product['price'] ?? (is_object($productDetails) ? $productDetails->getPriceNet() : $productDetails['price_net'])
                    ];
                }
            }
        }
        return $newData;
    }

    /**
     * PATCH /ajax/client-orders/{id} {status} : « Oznacz jako wysłane » (3) ou « Archiwizuj » sans départ (5) depuis la
     * liste, rien d'autre — toute autre colonne envoyée ici était écrite telle quelle dans la commande.
     */
    public function ajaxUpdateOrder($id)
    {
        $data = $this->getJson(Request::createFromGlobals());
        if (empty($data)) {
            return $this->json(['message' => 'Brak danych wejściowych'], 400);
        }
        $status = $data['status'] ?? null;
        if (array_diff(array_keys($data), ['id_order', 'status']) || !in_array($status, [CustomerOrderStatus::IN_TRANSIT, CustomerOrderStatus::ARCHIVED], true)) {
            return $this->json(['ok' => false, 'message' => 'Wybierz prawidłowy status zamówienia.'], 422);
        }
        try {
            if ($status === CustomerOrderStatus::ARCHIVED) {
                $this->fulfilment->archiveWithoutShipping((int) $id, 'Zarchiwizowane z listy zamówień bez wysyłki');
                return $this->json(['ok' => true, 'order_ids' => [(int) $id], 'message' => 'Zamówienie zarchiwizowano bez wysyłki.']);
            }
            $result = $this->fulfilment->shipFromList((int) $id, 'Oznaczone jako wysłane na liście zamówień');
            return $this->json(['ok' => true, 'order_ids' => $result['order_ids'], 'message' => $result['mode'] === 'local'
                ? 'Zamówienie oznaczono jako wysłane.' : 'Dane z WDT czekają na wysyłkę do sklepu (Stan wysyłek).']);
        } catch (\Throwable $e) {
            return $this->shipmentError($e, (int) $id);
        }
    }

    /** GET /ajax/client-orders/{id}/shop-dispatch[?invoice_id=] : factures du client, puis contenu de la livraison et son jeton. */
    public function ajaxInvoiceShipmentPreview($id)
    {
        $invoice = $_GET['invoice_id'] ?? null;
        if ($invoice !== null && !(is_string($invoice) && ctype_digit($invoice) && (int) $invoice > 0)) {
            return $this->json(['ok' => false, 'message' => 'Wybierz fakturę klienta.'], 422);
        }
        try {
            return $this->json(['ok' => true, 'preview' => $this->fulfilment->previewInvoiceShipment((int) $id, $invoice === null ? null : (int) $invoice)]);
        } catch (\Throwable $e) {
            return $this->shipmentError($e, (int) $id);
        }
    }

    /** POST /ajax/client-orders/{id}/shop-dispatch {invoice_id, confirmation} : la livraison confirmée part dans la file. */
    public function ajaxShipWithInvoice($id)
    {
        $data = $this->getJson(Request::createFromGlobals());
        if (!is_int($data['invoice_id'] ?? null) || $data['invoice_id'] < 1 || !is_string($data['confirmation'] ?? null)) {
            return $this->json(['ok' => false, 'message' => 'Wybierz fakturę klienta.'], 422);
        }
        try {
            $number = $this->fulfilment->shipWithInvoice((int) $id, $data['invoice_id'], $data['confirmation']);
            return $this->json(['ok' => true, 'message' => 'Dostawa z fakturą ' . $number . ' czeka na wysyłkę do sklepu (Stan wysyłek).']);
        } catch (\Throwable $e) {
            return $this->shipmentError($e, (int) $id);
        }
    }

    /** POST /ajax/client-orders/{id}/stage {stage} : Oczekujące / W przygotowaniu / Gotowe do wysyłki. */
    public function ajaxSetStage($id)
    {
        $stage = $this->getJson(Request::createFromGlobals())['stage'] ?? null;
        try {
            $informed = $this->shipmentStatuses->setStage((int) $id, is_string($stage) ? $stage : '', user('id') ? (int) user('id') : null);
            return $this->json(['ok' => true, 'message' => $informed ? 'Etap zapisany, sklep go potwierdził.' : 'Etap zapisany.']);
        } catch (\Throwable $e) {
            return $this->shipmentError($e, (int) $id);
        }
    }

    /** Erreur d'expédition en clair : message de l'ERP (DomainException) ou code traduit, jamais de détail technique. */
    private function shipmentError(\Throwable $e, int $id): Response
    {
        if ($e instanceof \DomainException) {
            return $this->json(['ok' => false, 'message' => $e->getMessage()], 409);
        }
        // Refus déjà rédigé pour l'écran (pas un code) : proforma payée, boutique à prévenir…
        if ($e instanceof CustomException && $e->getCode() === 409 && !preg_match('/^[A-Z][A-Z0-9_]+(:|$)/', $e->getMessage())) {
            return $this->json(['ok' => false, 'message' => $e->getMessage()], 409);
        }
        error_log('[shipment] order=' . $id . ' ' . get_class($e) . ' ' . $e->getMessage());
        $message = match ($e->getMessage()) {
            'MISSING_ORDER' => 'Nie znaleziono zamówienia.',
            'MISSING_INVOICE', 'EMPTY_WDT' => 'Brak dokumentu WDT lub pozycji na fakturze.',
            'ORDER_ALREADY_DELIVERED' => 'Sklep już przyjął tę dostawę.',
            'MISSING_CLIENT_CREDENTIALS' => 'Uzupełnij dane integracji klienta.',
            'CLIENT_NOT_INTEGRATED' => 'Klient nie ma sklepu franczyzy.',
            'MISSING_ORDER_KEY' => 'Brak numeru zamówienia z franczyzy.',
            'SHIPMENT_SCOPE_CHANGED' => 'Zmieniono zamówienia dostawy. Odśwież stronę i spróbuj ponownie.',
            'Nie można zmienić składu wysłanej dostawy.' => 'Nie można zmienić składu wysłanej dostawy.',
            default => 'Nie udało się zapisać wysyłki. Sprawdź dane zamówienia i ponów próbę.',
        };
        return $this->json(['ok' => false, 'message' => $message], 422);
    }

    /** [312] POST /ajax/client-orders/{id}/paid {paid: bool} : przełącznik opłacona / nieopłacona (proforma zamówienia). */
    public function ajaxSetPaid($id)
    {
        try {
            // [462] Stan wprost (true / false) : brak pola nie może już cofnąć « opłacona ».
            $in = $this->getJson(Request::createFromGlobals());
            $paid = $in['paid'] ?? null;
            if (!is_bool($paid)) return $this->json(['message' => 'Brak stanu płatności (opłacona : tak / nie).'], 422);
            return $this->json($this->payments->setPaid((int) $id, $paid, user('id') ? (int) user('id') : null, ($in['close_balance'] ?? null) === true));
        } catch (CustomException $e) {
            // Wpłacono tylko część : ekran pyta, czy zamknąć bez reszty (close_balance).
            if ($e->getMessage() === \App\Services\Document\ProformaPaidService::PARTIAL) return $this->json(['message' => $this->payments->partialText((int) $id), 'partial' => true], 409);
            $reason = \App\Services\Document\ProformaPaidService::reasonText($e->getMessage());
            $message = match (true) { $reason === $e->getMessage() => $reason, $reason === 'błąd zapisu' => 'Nie udało się zapisać płatności.',
                default => 'Proforma ' . $reason . ' — nie można jej oznaczyć jako opłaconej.' };
            return $this->json(['message' => $message], $e->getCode() ?: 422);
        } catch (\Throwable $e) {
            error_log('[order-paid] ' . $e->getMessage());
            return $this->json(['message' => 'Nie udało się zapisać płatności.'], 500);
        }
    }

    /** [312] POST /ajax/client-orders/{id}/remind {channel: email|sms} : ponowne przypomnienie o płatności. */
    public function ajaxRemind($id)
    {
        try {
            $channel = (string) ($this->getJson(Request::createFromGlobals())['channel'] ?? '');
            return $this->json($this->payments->remind((int) $id, $channel, user('id') ? (int) user('id') : null));
        } catch (CustomException $e) {
            return $this->json(['message' => $e->getMessage()], $e->getCode() ?: 422);
        } catch (\Throwable $e) {
            error_log('[order-remind] ' . $e->getMessage());
            return $this->json(['message' => 'Nie udało się wysłać przypomnienia : ' . $e->getMessage()], 500);
        }
    }

    /**
     * Archive : « Powiadom sklep » (WDT jamais envoyé : tout le WDT, une livraison) et « Wyślij ponownie dane z WDT »
     * (nouvelle version). Réponse sans détail technique : messages de l'ERP d'origine ou codes traduits.
     */
    public function ajaxNotifyIntegrated($id)
    {
        $data = $this->getJson(Request::createFromGlobals());
        if (empty($data)) {
            return $this->json(['message' => 'Brak danych wejściowych'], 400);
        }
        try {
            $result = $this->orderService->notifyIntegrated((int) $id);
            $count = count($result['order_ids']);
            return $this->json(['ok' => true, 'mode' => $result['mode'], 'order_ids' => $result['order_ids'], 'message' => $result['mode'] === 'resend'
                ? 'Nowa wersja danych dostawy czeka na wysyłkę do sklepu (Stan wysyłek).'
                : 'Dane z WDT (' . $count . ' ' . ($count === 1 ? 'zamówienie' : 'zamówienia') . ') czekają na wysyłkę do sklepu (Stan wysyłek).']);
        } catch (\Throwable $e) {
            return $this->shipmentError($e, (int) $id);
        }
    }

    public function ajaxGetOrdersFromFranchise()
    {
        // [448] Plusieurs boutiques lentes (20 s chacune au plus) : plus de temps que la limite PHP par défaut ; et si PHP
        // s'arrête quand même (limite de temps, erreur fatale), le bouton reçoit un JSON avec la raison au lieu d'une page vide.
        @set_time_limit(300);
        $collector = $this->syncStatus->collector();
        if ($collector['refuse']) return $this->json(['message' => $collector['text'] . ' ' . $collector['note']], 409);
        register_shutdown_function(static function (): void {
            $e = error_get_last();
            if ($e === null || !in_array($e['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR], true) || headers_sent()) return;
            while (ob_get_level() > 0) ob_end_clean();
            http_response_code(500);
            header('Content-Type: application/json');
            $timeout = str_contains((string) $e['message'], 'Maximum execution time');
            echo json_encode(['message' => $timeout
                ? 'Pobieranie przerwane : sklepy odpowiadają zbyt wolno (limit czasu serwera). Zamówienia już pobrane są zapisane ; spróbuj ponownie za kilka minut.'
                : 'Pobieranie przerwane przez błąd serwera : ' . mb_substr((string) $e['message'], 0, 200)], JSON_UNESCAPED_UNICODE);
        });

        try {
            $run = $this->synchronization->orders(user('id') ? (int) user('id') : null);
            // [445] Un passage (automatique toutes les 5 min ou un autre clic) est déjà en cours : pas un échec.
            if (!empty($run['result']['busy'])) {
                return $this->json(['message' => 'Pobieranie zamówień już trwa (automatyczne co 5 minut albo inny użytkownik) — odśwież stronę za minutę.', 'busy' => true], 409);
            }
            $report = $run['report'];
            if (!$report['shops']) {
                return $this->json(['message' => $run['ok'] ? 'Brak klientów franczyzowych (sklepów) w ERP.' : 'Nie można odczytać listy sklepów w ERP — nic nie pobrano.'], 500);
            }
        } catch (\Throwable $e) {
            error_log(date('Y-m-d H:i:s') . ' [order_manual_collector] ' . $e->getMessage());
            return $this->json(['message' => 'Pobieranie zamówień przerwane : ' . \App\Services\Client\Order\OrderCollectorService::reasonText($e->getMessage())], 500);
        }
        // [261] Bilan réel : sans boutique configurée ni réponse, ce n'est pas un succès.
        $ok = $report['answered'] > 0;
        return $this->json(['message' => \App\Services\Client\Order\OrderCollectorService::reportMessage($report), 'report' => $report], $ok ? 200 : 502);
    }

    /** Ostatnie pobranie zamówień ze sklepów (page_components/synchronization_status) : liczniki i kody, bez danych połączeń. */
    public function ajaxSynchronizationStatus()
    {
        if (!$this->access->canSee(user('id') ? (int) user('id') : null, '/client-orders')) {
            return $this->json(['message' => 'Brak uprawnień.'], 403);
        }
        $response = $this->json($this->syncStatus->latest('orders_import'));
        $response->headers->set('Cache-Control', 'no-store');
        return $response;
    }

    public function ajaxGetPickingList()
    {
        $request = Request::createFromGlobals();
        $data = $this->getJson($request);

        $ids = array_values(array_unique(array_filter(array_map(static fn($v) => is_scalar($v) ? (int) $v : 0, $data), static fn(int $v) => $v > 0)));
        if (!$this->orderService->checkOrderQuantityForPickingList($ids)) {
            return $this->json(['message' => 'Zaznacz przynajmniej jedno zamówienie.'], 422);
        }
        try {
            $resp = $this->orderService->getPickingList($ids, [
                'source' => 'web',
                'user_id' => user('id') !== '' ? (int) user('id') : null,
            ]);
        } catch (\Throwable $e) {
            error_log('[picking-list] ' . get_class($e) . ' ' . $e->getMessage());
            return $this->json(['message' => $e instanceof \DomainException ? $e->getMessage() : 'Nie udało się przygotować listy kompletacyjnej. Odśwież listę zamówień i spróbuj ponownie.'], $e instanceof \DomainException ? 409 : 500);
        }

        $pdfData = $resp['file_string'];
        $filename = htmlspecialchars($resp['filename']);

        return new Response(
            $pdfData,
            200,
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "attachment; filename={$filename}",
                'Content-Length' => strlen($pdfData),
            ]
        );
    }

    public function showChangelog($id)
    {
        // Usunięte zamówienie : historia zostaje do odczytu.
        $data['row']       = $this->orderService->getById($id) ?: ['id' => (int) $id, 'missing' => true];
        $data['changelog'] = $this->orderService->getChangelog($id);
        $this->view("client/order/changelog", $data);
    }


    public function ajaxPushSupplement($id)
    {
        $problems = $this->pushSupplement((int) $id);
        return $problems ? $this->json(['ok' => false, 'message' => 'Domówienie nie dotarło do sklepu. Sprawdź dane sklepu w karcie klienta i Stan wysyłek, potem wyślij ponownie.'], 502)
            : $this->json(['ok' => true, 'message' => 'Domówienie zostało przesłane do sklepu.']);
    }
}
