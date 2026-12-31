<?php
namespace App\Controllers\Web\Shipping;

use App\Core\Web\BaseController;
use App\Repositories\Ksef\KsefSubmissionRepository;
use App\Services\Ksef\KsefSubmissionService;
use App\Services\Organization\PageAccessService;
use Symfony\Component\HttpFoundation\Response;

/**
 * KSeF wysyłki : wyślij WDT, odśwież statusy, pobierz UPO. App sprawdza prawa tylko dla stron : tu to samo prawo co ekran
 * « Wysyłki i dokumenty » (/shipments, prawo « shipping »), także dla przycisku z kolejki « Do obsłużenia ».
 */
final class KsefSubmissionController extends BaseController
{
    private const PATH = '/shipments';
    private const DENIED = 'Brak dostępu do wysyłek i dokumentów : poproś administratora o prawo « Wysyłka ».';

    public function __construct(private KsefSubmissionService $service, private KsefSubmissionRepository $submissions, private PageAccessService $access) {}

    public function send(int $id)
    {
        if (!$this->allowed()) return $this->json(['ok' => false, 'message' => self::DENIED], 403);
        try {
            $row = KsefSubmissionService::publicRow($this->service->sendForShipment($id, $this->userId()));
            // Wynik nieznany nie jest sukcesem : osobny komunikat, wiersz pokazuje « Do sprawdzenia ».
            if ($row['status'] === 'uncertain') return $this->json(['ok' => false, 'message' => $row['message'], 'submission' => $row], 422);
            $test = $row['environment'] === 'test' ? ' (środowisko testowe — bez znaczenia dla prawdziwego KSeF)' : '';
            $message = $row['status'] === 'accepted' ? 'Ta faktura jest już przyjęta w KSeF' . $test . '.' : 'Faktura przekazana do KSeF' . $test . '. Odpowiedź (przyjęta / odrzucona) za kilka minut.';
            return $this->json(['ok' => true, 'message' => $message, 'submission' => $row]);
        } catch (\Throwable $e) {
            $row = $this->submissions->findByShipmentId($id);
            return $this->json(['ok' => false, 'message' => $e->getMessage()] + ($row !== [] ? ['submission' => KsefSubmissionService::publicRow($row)] : []), 422);
        }
    }

    public function refreshStatuses()
    {
        if (!$this->allowed()) return $this->json(['ok' => false, 'message' => self::DENIED], 403);
        try {
            $result = $this->service->refreshPendingStatuses();
            if (isset($result['loginError'])) return $this->json(['ok' => false, 'message' => $result['loginError'], 'result' => $result], 422);
            return $this->json(['ok' => true, 'message' => 'Odświeżono statusy KSeF.', 'result' => $result]);
        } catch (\Throwable $e) {
            return $this->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }
    }

    public function upo(int $id): Response
    {
        if (!$this->allowed()) return new Response(self::DENIED, 403, ['Content-Type' => 'text/plain; charset=UTF-8']);
        $submission = $this->submissions->findByShipmentId($id);
        if (empty($submission['upo_xml'])) return new Response('UPO nie jest jeszcze dostępne.', 404, ['Content-Type' => 'text/plain; charset=UTF-8']);
        return new Response((string) $submission['upo_xml'], 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="UPO_KSeF_' . $id . '.xml"']);
    }

    private function allowed(): bool
    {
        return $this->access->canSee($this->userId(), self::PATH);
    }

    private function userId(): ?int
    {
        $id = user('id');
        return $id ? (int) $id : null;
    }
}
