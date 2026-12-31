<?php
namespace App\Controllers\Web\Document;

use App\Core\Web\BaseController;
use App\Exceptions\CustomException;
use App\Services\Document\WDTService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class WDTController extends BaseController
{
    private WDTService $WDTService;

    public function __construct(WDTService $WDTService)
    {
        $this->WDTService = $WDTService;
    }

    public function productOverview($id)
    {
        $data['id_wdt'] = $id;
        $data['rows'] = $this->WDTService->getProductsByIdWdt($id);
        $data['lockReason'] = $this->WDTService->lockReason((int) $id);
        $data['isLocked'] = $data['lockReason'] !== null;
        $data['shopOrder'] = $this->WDTService->orderWithOldShopPrices((int) $id);

        $this->view("document/wdt/edit_products", $data);
    }

    public function ajaxUpdateProduct($id, $idProduct)
    {
        $request = Request::createFromGlobals();
        $data    = $this->getJson($request);

        if (empty($data)) {
            return $this->json(['message' => 'Brak danych wejściowych'], 400);
        }

        try {
            $result = $this->WDTService->updateProduct($id, $idProduct, $data);
        } catch (\Throwable $exception) {
            if ($exception->getMessage() === 'ORDER_ALREADY_DELIVERED') return $this->json(['message' => 'Sklep już przyjął tę dostawę : pozycji WDT nie można zmieniać.'], 409);
            $code = (int) $exception->getCode();
            if ($exception instanceof CustomException && $code >= 400 && $code < 500) return $this->json(['message' => $exception->getMessage()], $code);
            error_log('[wdt-price] ' . $id . '/' . $idProduct . ' : ' . $exception->getMessage());
            return $this->json(['message' => 'Cena nie została zapisana. Spróbuj ponownie za chwilę.'], 500);
        }

        return $this->json(['message' => 'Cena zapisana. Wartość faktury : ' . number_format((float) $result['total_net'], 2, ',', ' ') . ' €.'
            . ($result['warning'] ? ' ' . $result['warning'] : '')
            . ($this->WDTService->orderWithOldShopPrices((int) $id) !== null ? ' Sklep ma jeszcze starą cenę : po poprawkach wyślij mu dane ponownie.' : ''), 'total_net' => $result['total_net'], 'warning' => $result['warning']], 200);
    }

    public function ajaxGenerateWDTDocument($id)
    {
        $respDoc = $this->handleAction(function () use ($id) {
            return $this->WDTService->generateDocumentPDF($id);
        }, default: false);

        if (empty($respDoc['file_string'])) {
            return $this->fileError($respDoc, 'Nie udało się utworzyć dokumentu WDT.');
        }

        $pdfData  = $respDoc['file_string'];
        $filename = htmlspecialchars($respDoc['filename']);

        return new Response(
            $pdfData,
            200,
            [
                'Content-Type'        => 'application/pdf',
                'Content-Disposition' => "attachment; filename={$filename}",
                'Content-Length'      => strlen($pdfData),
            ]
        );
    }
}
