<?php
namespace App\Controllers\Web\Document;

use App\Core\Web\BaseController;
use App\Exceptions\CustomException;
use App\Services\Client\Order\OrderService;
use App\Services\Document\ProformaService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class ProformaController extends BaseController
{
    private ProformaService $proformaService;

    public function __construct(
        ProformaService $proformaService,
        private OrderService $orderService,
        private \App\Services\Document\ProformaPaidService $paid
    )
    {
        $this->proformaService = $proformaService;
    }

    public function overview()
    {
        $data['rows'] = $this->proformaService->getGenerated();
        $this->view("document/proforma/overview", $data);
    }

    public function ajaxInsertProformaFromOrder($idOrder)
    {
        if (empty($idOrder)) {
            return $this->json(['message' => 'Brak danych wejściowych'], 400);
        }

        $result = $this->handleAction(function () use ($idOrder) {
            return $this->proformaService->insertFromOrder($idOrder);
        }, default: false);

        return $this->json($result, $result ? 200 : 500);
    }

    public function ajaxGenerateProformaDocument($id)
    {
        $respDoc = $this->handleAction(function () use ($id) {
            return $this->proformaService->generateDocumentPDF($id);
        }, default: false);

        if (!$respDoc || !isset($respDoc['file_string'], $respDoc['filename'])) {
            return $this->json(['message' => $this->errors], 500);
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

    public function ajaxMarkProformaPaid($id): Response
    {
        // [462] A-18 : même enregistrement que Przypomnienia płatności (ProformaPaidService : idempotent, journalisé).
        $state = null;
        $close = ($this->getJson(Request::createFromGlobals())['close_balance'] ?? null) === true;
        $result = $this->handleAction(function () use ($id, &$state, $close) {
            $userId = user('id');
            $state = $this->paid->markOne((int) $id, $userId ? (int) $userId : null, 'proforma_documents', $close);
            return true;
        }, default: false);

        $status = (int) ($result['code'] ?? 500);
        if (!empty($result['ok'])) {
            return $this->json(['message' => $state === 'already' ? 'Proforma była już opłacona — bez zmian.' : 'Proforma została oznaczona jako opłacona. Jej pozycje są teraz niezmienne.'], 200);
        }

        if (($result['error'] ?? null) === \App\Services\Document\ProformaPaidService::PARTIAL) {
            $number = (string) ($this->proformaService->getById((int) $id)['doc_num'] ?? '');
            return $this->json(['message' => \App\Services\Document\ProformaPaidService::partialText($number, (float) $this->paid->missing((int) $id)), 'partial' => true], 409);
        }

        return $this->json(['message' => isset($result['error']) ? 'Nie udało się oznaczyć proformy jako opłaconej : ' . \App\Services\Document\ProformaPaidService::reasonText((string) $result['error']) . '.' : 'Nie udało się oznaczyć proformy jako opłaconej.'], $status);
    }

    public function ajaxRegenerateUnpaidProforma($idOrder): Response
    {
        try {
            $newProformaId = $this->orderService->regenerateUnpaidProforma((int) $idOrder);
            return $this->json([
                'data' => $newProformaId,
                'message' => 'Poprzednia proforma została anulowana, a nowa została wygenerowana z aktualnego zamówienia.'
            ], 200);
        } catch (CustomException $exception) {
            return $this->json(['message' => $exception->getMessage()], $exception->getCode() ?: 422);
        } catch (\Throwable $exception) {
            error_log((string) $exception);
            return $this->json(['message' => 'Nie udało się wygenerować nowej proformy.'], 500);
        }
    }
}
