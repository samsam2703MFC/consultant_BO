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
        try {
            $id = (int) $this->proformaService->insertFromOrder((int) $idOrder);
            $number = (string) ($this->proformaService->getById($id)['doc_num'] ?? '');
            return $this->json(['ok' => true, 'id' => $id, 'doc_num' => $number, 'message' => 'Proforma ' . $number . ' została wystawiona.']);
        } catch (\Throwable $e) {
            $code = $e instanceof CustomException ? (int) $e->getCode() : 500;
            return $this->json(['ok' => false, 'message' => ProformaService::reasonText($e)], $code >= 400 && $code < 600 ? $code : 500);
        }
    }

    public function ajaxGenerateProformaDocument($id)
    {
        $respDoc = $this->handleAction(function () use ($id) {
            return $this->proformaService->generateDocumentPDF($id);
        }, default: false);

        if (empty($respDoc['file_string'])) {
            return in_array($respDoc['error'] ?? '', ['PROFORMA_NOT_FOUND', 'PROFORMA_PRODUCTS_NOT_FOUND'], true)
                ? $this->fileError(['code' => $respDoc['code'] ?? 404], 'Proforma nie istnieje albo nie ma pozycji.') : $this->fileError($respDoc, 'Nie udało się przygotować PDF proformy.');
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
            $oldProformaId = (int) ($this->orderService->getById((int) $idOrder)['id_proforma'] ?? 0);
            $newProformaId = $this->orderService->regenerateUnpaidProforma((int) $idOrder);
            $notice = $this->paid->replacedText($oldProformaId, $newProformaId);
            return $this->json([
                'data' => $newProformaId,
                'message' => 'Poprzednia proforma została anulowana, a nowa została wygenerowana z aktualnego zamówienia.' . ($notice !== '' ? ' ' . $notice : '')
            ], 200);
        } catch (\Throwable $exception) {
            $code = $exception instanceof CustomException ? (int) $exception->getCode() : 500;
            return $this->json(['message' => ProformaService::reasonText($exception)], $code >= 400 && $code < 600 ? $code : 500);
        }
    }
}
