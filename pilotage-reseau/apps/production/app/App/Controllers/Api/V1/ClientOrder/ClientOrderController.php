<?php
namespace App\Controllers\Api\V1\ClientOrder;


use App\Core\Api\BaseController;
use App\Core\Api\ResponseHandler;
use App\Exceptions\CustomException;
use App\Services\Client\Order\OrderService;
use App\Services\Document\ProformaService;

class ClientOrderController extends BaseController
{

    private OrderService $orderService;
    private ProformaService $proformaService;
    private \App\Services\Client\ApiCommunication\ProformaService $communicationProformaService;

    public function __construct(
        OrderService $orderService,
        ProformaService $proformaService,
        \App\Services\Client\ApiCommunication\ProformaService $communicationProformaService,
    )
    {
        $this->orderService = $orderService;
        $this->proformaService = $proformaService;
        $this->communicationProformaService = $communicationProformaService;
    }

    public function insertOrder()
    {
        $data = $this->getValueFromPostRequest();
        if(empty($data))
            ResponseHandler::sendError('MISSING_DATA', 400);

        // [445] L'envoi des commandes par les boutiques (push) est remplacé par la récupération (pull, Bin/poller.php toutes
        // les 5 minutes, « Pobierz zamówienia ») : la méthode d'insertion de cette route n'existe plus (commentée dans
        // OrderService) et chaque appel finissait en erreur fatale PHP sans réponse JSON. Réponse claire à la place ; rien
        // n'est écrit (cette route n'a pas d'authentification).
        ResponseHandler::sendError('ORDER_PUSH_RETIRED: orders are pulled by the ERP from the shop (POST {webhooks_base_url}/webhooks/material-orders/pull every 5 minutes)', 410);
    }

    public function test()
    {
//        $result = $this->proformaService->doSomething();
        $result = "XD";
        return ['status' => 'ok', 'data' => $result];
    }
}