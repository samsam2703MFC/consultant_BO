<?php
namespace App\Controllers\Web\Logistics;

use App\Core\Web\BaseController;
use App\Core\Web\JsonErrors;
use App\Services\Logistics\LogisticsService;
use App\Services\Logistics\VehicleCreationService;
use Symfony\Component\HttpFoundation\Request;

/** Logistyka : klienci dnia na trasach i pojazdach, palety i waga, trasy, pojazdy z pojemnością, lista załadunku. */
class LogisticsController extends BaseController
{
    use JsonErrors;

    public function __construct(private LogisticsService $logistics, private \App\Services\Logistics\DriverService $driver, private VehicleCreationService $vehicleCreation,
        private \App\Services\Logistics\DriverContractService $driverContracts) {}

    public function day()
    {
        $date = (string) ($_GET['date'] ?? '') ?: $this->logistics->defaultDate();
        try {
            $data = $this->logistics->day($date);
        } catch (\Throwable $e) {
            $data = $this->logistics->day($this->logistics->defaultDate());
        }
        // view() nadpisuje „warnings” : ostrzeżenia dnia idą jako „notices”.
        $data['notices'] = $data['warnings'];
        unset($data['warnings']);
        // Tablet kierowcy : dostarczono / problem u klienta.
        $data['delivery'] = $this->driver->statuses($data['date']);
        $this->view('logistics/day', $data);
    }

    /** Tydzień : ciężarówki dzień po dniu z wypełnieniem (palety i %). */
    public function week()
    {
        try {
            $data = $this->logistics->week((string) ($_GET['date'] ?? '') ?: date('Y-m-d'));
        } catch (\Throwable $e) {
            $data = $this->logistics->week(date('Y-m-d'));
        }
        $this->view('logistics/week', $data);
    }

    public function loadingList()
    {
        $data = $this->logistics->day((string) ($_GET['date'] ?? date('Y-m-d')));
        $vehicleId = (int) ($_GET['vehicle'] ?? 0);
        $truck = null;
        foreach ($data['fleet'] as $t) if ($t['id'] === $vehicleId) $truck = $t;
        $this->view('logistics/loading_list', ['day' => $data, 'truck' => $truck]);
    }

    public function vehicles()
    {
        $data = $this->logistics->vehicles() + $this->vehicleCreation->choices();
        // [309] Kierowcy : etat / zlecenie, pojazd, trasa, umowa zlecenia na przewóz.
        $data['driver_rows'] = $this->driverContracts->drivers();
        if (($_SESSION['vehicle_created']['id'] ?? null) === (int) ($_GET['created'] ?? 0)) {
            $data['created'] = $_SESSION['vehicle_created'];
            unset($_SESSION['vehicle_created']);
        }
        // « Dodaj pojazd » z listy przewoźnika : przewoźnik wybrany od razu.
        $data['preselect_carrier'] = (int) ($_GET['carrier'] ?? 0);
        // [458] Jedna lista pojazdów (dawniej też Przewoźnicy › Pojazdy) : ?carrier= zawęża listę do przewoźnika,
        // ?vehicle= otwiera dane pojazdu i kierowcy (dawny adres edycji pojazdu).
        $data['carrier_filter'] = null;
        if ($data['preselect_carrier'] > 0) {
            $own = array_values(array_filter($data['vehicles'], fn($v) => (int) $v['id_carrier'] === $data['preselect_carrier']));
            $data['carrier_filter'] = ['id' => $data['preselect_carrier'], 'name' => $own[0]['carrier'] ?? (array_column($data['carriers'], 'name', 'id')[$data['preselect_carrier']] ?? '')];
            $data['vehicles'] = $own;
        }
        $data['open_vehicle'] = (int) ($_GET['vehicle'] ?? 0);
        $this->view('logistics/vehicles', $data);
    }

    public function tours()
    {
        $data = $this->logistics->tours();
        $data['notices'] = $data['warnings'];
        unset($data['warnings']);
        $this->view('logistics/tours', $data);
    }

    public function createTour()
    {
        return $this->respond(fn() => ['message' => 'Dodano trasę.', 'data' => ['id' => $this->logistics->createTour($this->input(), $this->userId())]], 201);
    }

    public function updateTour($id)
    {
        return $this->respond(fn() => ['message' => 'Zapisano trasę.', 'data' => $this->logistics->updateTour((int) $id, $this->input(), $this->userId())]);
    }

    public function deleteTour($id)
    {
        return $this->respond(fn() => ['message' => 'Usunięto trasę.', 'data' => $this->logistics->deleteTour((int) $id)]);
    }

    public function setTourVehicles($id)
    {
        return $this->respond(fn() => ['message' => 'Zapisano pojazdy trasy.', 'data' => $this->logistics->setTourVehicles((int) $id, $this->input())]);
    }

    public function setTourCustomers($id)
    {
        return $this->respond(function () use ($id) {
            $data = $this->logistics->setTourCustomers((int) $id, $this->input());
            $moved = array_map(fn($m) => "{$m['customer']} (z trasy {$m['tour']})", $data['moved']);
            return ['message' => 'Zapisano klientów trasy.' . ($moved ? ' Przeniesiono z tras w te same dni: ' . implode(', ', $moved) . '.' : ''), 'data' => $data];
        });
    }

    public function assign()
    {
        try {
            $this->logistics->assign($this->getJson(Request::createFromGlobals()), $this->userId());
            return $this->json(['message' => 'Zapisano przydział.']);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    /** [331] PUT /ajax/logistics/stops {date, customers: [id…], reset?} : kolejność dostaw na ten dzień. */
    public function reorderStops()
    {
        try {
            $in = $this->getJson(Request::createFromGlobals());
            $this->logistics->reorderStops((string) ($in['date'] ?? ''), (array) ($in['customers'] ?? []), !empty($in['reset']), $this->userId());
            return $this->json(['message' => !empty($in['reset']) ? 'Przywrócono kolejność stałej trasy.' : 'Zapisano kolejność dostaw na ten dzień.']);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    public function saveVehicle($id)
    {
        try {
            $this->logistics->saveVehicle((int) $id, $this->getJson(Request::createFromGlobals()), $this->userId());
            return $this->json(['message' => 'Zapisano pojazd.']);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    public function addVehicle()
    {
        try {
            $result = $this->vehicleCreation->create($this->getJson(Request::createFromGlobals()), $this->userId());
            $_SESSION['vehicle_created'] = $result;
            return $this->json(['message' => 'Dodano pojazd.', 'data' => $result], 201);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    public function savePalletData($id)
    {
        try {
            $result = $this->logistics->savePalletData((int) $id, $this->getJson(Request::createFromGlobals()));
            return $this->json(['message' => $result['consistent'] ? 'Zapisano dane paletowe.' : 'Zapisano — uwaga: warstwy × kartony na warstwę ≠ kartony na paletę.', 'data' => $result]);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    private function respond(callable $fn, int $status = 200)
    {
        try {
            return $this->json($fn(), $status);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    private function input(): array
    {
        return $this->getJson(Request::createFromGlobals());
    }

    private function userId(): ?int
    {
        $id = user('id');
        return $id ? (int) $id : null;
    }
}
