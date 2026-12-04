<?php
namespace App\Controllers\Web\Carrier;

use App\Core\Web\BaseController;
use App\Services\Carrier\ProductCarrierVehicleService;


class ProductCarrierVehicleController extends BaseController
{

    private ProductCarrierVehicleService $productCarrierVehicleService;


    public function __construct(
        ProductCarrierVehicleService $productCarrierVehicleService
    )
    {
        $this->productCarrierVehicleService = $productCarrierVehicleService;
    }

    // [458] Lista pojazdów przewoźnika i formularz edycji : przeniesione do Logistyka › Pojazdy i kierowcy
    // (/logistics/vehicles?carrier=…, wiersz pojazdu « Dane pojazdu i kierowcy ») — dawne adresy przekierowane.

    public function deleteVehicle($id)
    {
        $data['row'] = $this->productCarrierVehicleService->getById($id);

        if ($_SERVER['REQUEST_METHOD'] == "POST") {
            $this->handleAction(function () use ($id, $data) {
                if (!empty($data['row'])) $this->productCarrierVehicleService->delete($id);
                header('Location: ' . ROOT . '/logistics/vehicles' . (!empty($data['row']) ? '?carrier=' . (int) $data['row']['id_carrier'] : ''));
                exit;
            }, default: false);
        }

        $this->view("carrier/product/vehicle/delete", $data);
    }

    public function ajaxGetVehiclesByCarrier($id)
    {
        $resp = $this->productCarrierVehicleService->getByIdCarrier($id);

        if (!$resp) {
            return $this->json(['message' => 'Brak danych dla tej wartości'], 404);
        }

        return $this->json($resp);
    }
}