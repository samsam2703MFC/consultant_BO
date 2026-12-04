<?php
namespace App\Controllers\Web\Product;

use App\Core\Web\BaseController;
use App\Core\Web\JsonErrors;
use App\Services\Workshop\Execution\DevProductService;
use Symfony\Component\HttpFoundation\Request;

/**
 * Nowe produkty (CRM) : tablica etapów (pomysł → test 1 → test 2 → receptura → wprowadzenie → wprowadzony), karta
 * produktu (grupa i jej tablet, testy zaplanowane i zrobione na tablecie ze zdjęciami, etap, wprowadzenie), film,
 * notatki, zdjęcia wzorcowe.
 */
class DevProductController extends BaseController
{
    use JsonErrors;

    public function __construct(
        private DevProductService $dev,
        private \App\Services\Product\Test\TestProductService $testProducts,
        private \App\Services\Product\Test\TestProductTypeService $types,
        private \App\Services\Product\Category\ProductCategoryService $categories,
        private \App\Services\Employee\Section\ProductionSectionService $sections,
        private \App\Services\Product\Test\StatusStageService $statusStages
    ) {
    }

    public function pipeline()
    {
        $group = filter_var($_GET['group'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        // [460] C-15 : baner, dopóki produkty mają tylko dawny status (bez etapu).
        $this->view('product/test_product/pipeline', $this->dev->pipeline($group === false ? null : $group) + ['status_pending' => $this->statusStages->pendingCount()]);
    }

    /** [460] C-15 (maquette 2) : produkty z samym dawnym « Status » — proponowany etap, zaznaczenie, « Zatwierdź etapy (n) ». */
    public function statuses()
    {
        $flash = $_SESSION['status_stages'] ?? null;
        unset($_SESSION['status_stages']);
        $this->view('product/test_product/statuses', ['rows' => $this->statusStages->pending(), 'choices' => \App\Services\Product\Test\StatusStageService::choices(), 'flash' => $flash]);
    }

    public function saveStatuses()
    {
        try {
            $r = $this->statusStages->apply((array) ($_POST['ids'] ?? []), (array) ($_POST['stage'] ?? []), $this->userId());
            $msg = $r['applied'] ? 'Zatwierdzono etapy : ' . $r['applied'] . '. Dawny status został zapisany w historii produktu.' : 'Nic nie zatwierdzono — zaznacz produkty z wybranym etapem.';
            if ($r['skipped']) $msg .= ' Pominięte (bez etapu albo już ustawione) : ' . $r['skipped'] . '.';
            $_SESSION['status_stages'] = ['ok' => $r['applied'] > 0, 'message' => $msg];
        } catch (\Throwable $e) {
            error_log('[status-stages] ' . $e->getMessage());
            $_SESSION['status_stages'] = ['ok' => false, 'message' => 'Nie udało się zapisać etapów — nic nie zostało zmienione.'];
        }
        header('Location: ' . ROOT . '/test-products/statuses');
        exit;
    }

    public function tablet($id)
    {
        $data = $this->dev->sheet((int) $id) + ['max_photos' => DevProductService::MAX_PHOTOS];
        // [456] Karta nowego produktu : sekcja « Dane » (dawna strona edycji) — typ, nazwa, kategoria, dział, etykieta.
        $data['data_row'] = $this->testProducts->getById((int) $id) ?: [];
        $data['data_types'] = $this->types->findAll() ?: [];
        $data['data_categories'] = $this->categories->findAll() ?: [];
        $data['data_sections'] = $this->sections->getAll() ?: [];
        $data['stage_history'] = $this->statusStages->history((int) $id);
        $data['data_flash'] = $_SESSION['test_product_data'] ?? null;
        unset($_SESSION['test_product_data']);
        $this->view('product/test_product/tablet', $data);
    }

    /** Nowy produkt w rozwoju z tablicy : nazwa, grupa, data docelowa, notatki. */
    public function create()
    {
        try {
            $id = $this->dev->create($this->getJson(Request::createFromGlobals()), $this->userId());
            return $this->json(['message' => 'Dodano produkt.', 'data' => ['id' => $id, 'url' => '/test-products/' . $id . '/tablet']], 201);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    public function planTrial($id)
    {
        try {
            return $this->json(['message' => 'Zaplanowano test — pojawi się na tablecie grupy.', 'data' => $this->dev->planTrial((int) $id, $this->getJson(Request::createFromGlobals()), $this->userId())], 201);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    public function cancelTrial($id, $trialId)
    {
        try {
            return $this->json(['message' => 'Usunięto zaplanowany test.', 'data' => $this->dev->cancelTrial((int) $id, (int) $trialId)]);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    public function setStage($id)
    {
        try {
            return $this->json(['message' => 'Zmieniono etap.', 'data' => $this->dev->setStage((int) $id, $this->getJson(Request::createFromGlobals()), $this->userId())]);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    public function launch($id)
    {
        try {
            return $this->json(['message' => 'Produkt wprowadzony.', 'data' => $this->dev->launch((int) $id, $this->getJson(Request::createFromGlobals()), $this->userId())]);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    public function setRecipe($id)
    {
        try {
            return $this->json(['message' => 'Zapisano recepturę testu.', 'data' => $this->dev->setRecipe((int) $id, $this->getJson(Request::createFromGlobals()) ?: [])]);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    public function trialPhoto($photoId)
    {
        return $this->image($this->dev->trialPhoto((int) $photoId));
    }

    public function save($id)
    {
        try {
            return $this->json(['message' => 'Zapisano.', 'data' => $this->dev->save((int) $id, $this->getJson(Request::createFromGlobals()), $this->userId())]);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    public function addPhoto($id)
    {
        try {
            return $this->json(['message' => 'Dodano zdjęcie.', 'data' => $this->dev->addPhoto((int) $id, $this->getJson(Request::createFromGlobals()), $this->userId())], 201);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    public function deletePhoto($id, $photoId)
    {
        try {
            return $this->json(['message' => 'Usunięto zdjęcie.', 'data' => $this->dev->deletePhoto((int) $id, (int) $photoId)]);
        } catch (\Throwable $e) {
            return $this->jsonError($e);
        }
    }

    /** [465] B2 : photo de « Nowy produkt » (étape, finition, qualité, produit, coupe), seulement celles de ce produit. */
    public function newProductPhoto($id, $photoId)
    {
        return $this->image($this->dev->newProductPhoto((int) $id, (int) $photoId));
    }

    public function photo($photoId)
    {
        return $this->image($this->dev->photo((int) $photoId));
    }

    private function image(?array $p)
    {
        if ($p === null) {
            http_response_code(404);
            return '';
        }
        header('Content-Type: ' . $p['mime']);
        header('Cache-Control: private, max-age=86400');
        header('X-Content-Type-Options: nosniff');
        return $p['image'];
    }

    private function userId(): ?int
    {
        $id = user('id');
        return $id ? (int) $id : null;
    }
}
