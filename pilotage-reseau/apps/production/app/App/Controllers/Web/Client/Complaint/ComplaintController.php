<?php


namespace App\Controllers\Web\Client\Complaint;

use App\Core\Route;
use App\Core\Web\BaseController;
use App\Exceptions\CustomException;
use App\Repositories\Complaint\ComplaintDeliveryRepository;
use App\Repositories\Complaint\ComplaintShopSyncRepository;
use App\Services\Client\Complaint\ComplaintCollectorService;
use App\Services\Client\Complaint\ComplaintDecisionService;
use App\Services\Client\Complaint\ComplaintService;
use App\Services\Client\Complaint\DocumentService;
use App\Services\Organization\PageAccessService;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

class ComplaintController extends BaseController
{
    /** Décision refusée ou impossible : ce que voit l'utilisateur (codes de ComplaintService). */
    private const DECISION_ERRORS = [
        'COMPLAINT_NOT_FOUND' => 'Nie znaleziono reklamacji.',
        'COMPLAINT_DELIVERY_PAUSED' => 'Wysyłka tej reklamacji do sklepu jest wstrzymana — nic nie zmieniono. Poproś administratora o jej wznowienie.',
        'PALLET_ALREADY_FOUND' => 'Sklep odnalazł paletę — zgłoszenie jest już zamknięte.',
        'REPLACEMENT_CORRECTION_REQUIRES_REVIEW' => 'Ta reklamacja jest już uznana jako wymiana, a towar czeka w « Zwroty do wysłania » albo już pojechał. '
            . 'Nie można jej cofnąć ani zmniejszyć ilości — odśwież stronę i sprawdź wysyłkę zamiennika.',
        'INVALID_COMPLAINT_ACCEPTED_QUANTITY' => 'Podaj ilość uznaną : pełne sztuki, od 0 do ilości zgłoszonej.',
        'INVALID_COMPLAINT_COMPENSATION' => 'Wybierz rekompensatę z listy : wymiana produktu, zwrot pieniędzy albo kredyt na konto.',
        'INVALID_COMPLAINT_UPDATE' => 'Niepoprawne dane decyzji. Odśwież stronę i spróbuj ponownie.',
    ];

    public function __construct(
        private ComplaintService $complaintService,
        private DocumentService $documentService,
        private ComplaintCollectorService $complaintCollectorService,
        private PageAccessService $access,
        private ComplaintShopSyncRepository $shopSync,
        private \App\Services\Client\CollectorSynchronizationService $synchronization,
        private \App\Services\Cron\SynchronizationStatusService $syncStatus,
        private ComplaintDecisionService $decisions,
        private ComplaintDeliveryRepository $delivery,
    )
    {

    }

    #[Route('GET', '/franchise-complaints')]
    public function overview()
    {
        $data['complaints'] = $this->complaintService->getComplaints();
        // [454] Audit UX A-47 : ?client= (lien depuis la fiche client) — seulement les réclamations de ce client.
        if (ctype_digit((string) ($_GET['client'] ?? ''))) {
            $clientId = (int) $_GET['client'];
            $data['complaints'] = array_values(array_filter($data['complaints'] ?? [], fn($c) => (int) ($c['id_customer'] ?? 0) === $clientId));
            $data['client_filter'] = ['id' => $clientId, 'name' => $data['complaints'][0]['customer_name'] ?? ('#' . $clientId)];
        }
        // ?shipment= (lien depuis l'archive, à côté des palettes) : réclamations de cette livraison.
        $shipment = (string) ($_GET['shipment'] ?? '');
        if (preg_match('/^[1-9][0-9]{0,63}$/D', $shipment)) {
            $data['complaints'] = array_values(array_filter($data['complaints'] ?? [], fn($c) => (string) ($c['delivery_shipment_key'] ?? '') === $shipment));
            $data['shipment_filter'] = ['key' => $shipment, 'document' => $data['complaints'][0]['invoice_num'] ?? null];
        }
        // Decyzja → sklep (29.11.2026) : le dernier envoi de chaque décision au panel, accepté ou non (n_complaint_shop_sync).
        if (is_array($data['complaints'])) {
            $ids = array_column($data['complaints'], 'id');
            $sync = $this->shopSync->byComplaintIds($ids);
            $delivery = $this->delivery->states($ids);
            if ($delivery) $data['delivery_waiting_text'] = $this->decisions->waitingText();
            foreach ($data['complaints'] as &$c) {
                $c['shop_sync'] = $sync[(int) ($c['id'] ?? 0)] ?? null;
                $c['delivery'] = $delivery[(int) ($c['id'] ?? 0)] ?? null; // null : hors de la file (envoi direct)
            }
            unset($c);
        }
        // Decyzja dla reklamacji spoza ERP (29.11.2026) : les clients franchisés et les décisions déjà envoyées par clé.
        $data['franchise_clients'] = $this->complaintService->franchiseClients();
        $data['external_decisions'] = $this->shopSync->externalAll(30);
        $data['next_shipping'] = $this->complaintService->getNextShippingDates();
        $data['collector'] = $this->syncStatus->collector();
        // [243] Przełącznik « Lista / Wykres » : dane osi czasu (błąd nie blokuje listy).
        try {
            $data['chart'] = $this->complaintService->chart();
        } catch (\Throwable $e) {
            error_log('[complaints-chart] ' . $e->getMessage());
            $data['chart'] = null;
        }

        $this->view('/client/complaint/overview', $data);
    }

    public function realisation($id)
    {
        $data['pending_product_info'] = $this->complaintService->getById($id);

        if ($_SERVER['REQUEST_METHOD'] == "POST") {
            $success = $this->handleAction(function () use ($id) {
                $this->complaintService->realise($id, $_POST);
                return true;
            }, default: false);

            if (!empty($success['ok'])) {
                header('Location: ' . ROOT . '/client-complaints/to-ship');
                exit;
            }
        }

        $this->view('/client/complaint/realisation', $data);
    }

    public function shippingList()
    {
        $data['unique_shipping_date'] = $this->complaintService->getUniqueShippingDate();

        $this->view('/client/complaint/document/picking_list_overview', $data);
    }

    public function shippingDocuments()
    {
        $data['generated_docs'] = $this->complaintService->getAll();

        $this->view('/client/complaint/document/shipping_documents_overview', $data);
    }


    #[Route('PATCH', '/ajax/franchise-complaints/{id:\d+}')]
    public function ajaxUpdateFranchiseComplaint($id)
    {
        try {
            $data = $this->getJson(Request::createFromGlobals());
        } catch (\TypeError) {
            $data = [];
        }
        if (empty($data)) {
            return $this->json(['message' => 'Brak danych wejściowych'], 400);
        }

        try {
            $queued = $this->decisions->save((int) $id, $data);
        } catch (\Throwable $e) {
            if ($e instanceof CustomException && isset(self::DECISION_ERRORS[$e->getMessage()])) {
                $text = self::DECISION_ERRORS[$e->getMessage()];
                return $this->json(['saved' => false, 'message' => $text, 'description' => $text], $e->getCode() >= 400 && $e->getCode() <= 499 ? $e->getCode() : 400);
            }
            $number = $this->reportDecisionFailure('save', (int) $id, false, $e);
            $text = 'Nie zapisano decyzji. Spróbuj ponownie, a jeśli błąd wróci, podaj wsparciu numer błędu : ' . $number . '.';
            return $this->json(['saved' => false, 'diagnostic_id' => $number, 'message' => $text, 'description' => $text], 503);
        }

        // La décision est enregistrée ; « shop » dit si le panel des franchisés l'a acceptée (sinon : son message,
        // et « Wyślij ponownie do sklepu » sur la réclamation). Décision en file (complaints.shop_queue) : elle part toute seule.
        $shop = $queued ?? $this->sendToShop((int) $id, null, $data['acceptance_status'] ?? null);
        return $this->json(['saved' => true, 'shop' => $shop]);
    }

    /**
     * Envoi de la décision enregistrée ; une panne de notre côté n'efface pas « saved » : elle devient un refus gardé sur la
     * réclamation, avec le numéro d'erreur et le bouton « Wyślij ponownie do sklepu ».
     */
    private function sendToShop(int $id, ?float $shopQty, ?string $status, bool $resend = false): array
    {
        try {
            return ($resend ? $this->decisions->resend($id, $shopQty) : null) ?? $this->complaintCollectorService->sendComplaintUpdate($id, $shopQty);
        } catch (\Throwable $e) {
            if ($e->getMessage() === 'COMPLAINT_DELIVERY_PAUSED') {
                return ['sent' => false, 'skipped' => true, 'code' => null, 'message' => self::DECISION_ERRORS['COMPLAINT_DELIVERY_PAUSED']];
            }
            $text = 'błąd wysyłania w ERP, numer błędu : ' . $this->reportDecisionFailure('shop', $id, true, $e);
            $this->shopSync->record($id, false, null, $text, $status, null);
            $this->shopSync->plan((int) $id, 1, null, false);
            return ['sent' => false, 'skipped' => false, 'code' => null, 'message' => $text];
        }
    }

    /** Une ligne de diagnostic sans texte d'exception ni donnée de la réclamation ; rend le numéro montré à l'utilisateur. */
    private function reportDecisionFailure(string $step, int $id, bool $saved, \Throwable $e): string
    {
        $number = bin2hex(random_bytes(8));
        $line = ['event' => 'complaint_decision_failed', 'step' => $step, 'diagnostic_id' => $number, 'complaint_id' => $id, 'saved' => $saved,
            'exception' => get_class($e), 'file' => basename($e->getFile()), 'line' => $e->getLine()];
        // Seuls nos codes d'erreur sont repris ; le texte d'une exception peut contenir une requête ou un secret.
        if (($e instanceof CustomException || $e instanceof \LogicException) && preg_match('/^[A-Z][A-Z0-9_]{2,80}$/D', $e->getMessage())) {
            $line['reason'] = $e->getMessage();
        }
        if ($e instanceof \PDOException) {
            $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
            if (preg_match('/^[A-Z0-9]{5}$/D', $sqlState)) $line['sqlstate'] = $sqlState;
            if (is_int($e->errorInfo[1] ?? null)) $line['driver_code'] = $e->errorInfo[1];
        }
        $line['trace'] = array_map(static fn(array $f) => ['file' => basename($f['file'] ?? ''), 'line' => $f['line'] ?? null, 'function' => $f['function'] ?? ''],
            array_slice($e->getTrace(), 0, 8));
        try {
            $this->writeDecisionDiagnostic($line);
        } catch (\Throwable) {
            // Le journal en panne ne remplace pas la réponse.
        }
        return $number;
    }

    /** Deux destinations indépendantes : un fichier à part et le journal PHP. */
    protected function writeDecisionDiagnostic(array $diagnostic): void
    {
        $line = '[complaint-decision] ' . json_encode($diagnostic, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        try {
            @file_put_contents($this->decisionDiagnosticLogPath(), date('Y-m-d H:i:s ') . $line . PHP_EOL, FILE_APPEND | LOCK_EX);
        } catch (\Throwable) {
        }
        error_log($line);
    }

    /** À côté de mysql_error.log (dossier gardé et rendu à www-data par la livraison). */
    protected function decisionDiagnosticLogPath(): string
    {
        return dirname(__DIR__, 4) . '/Log/complaint_decisions.log';
    }

    /**
     * POST {shop_qty?} — renvoie au panel des franchisés la décision déjà prise (29.11.2026). shop_qty : la quantité
     * acceptée dans l'unité du panel, quand il compte autrement que l'ERP (un carton « 6 x 1 l » = 1 au panel, 6 pièces
     * ici) ; la quantité de l'ERP, elle, ne change pas.
     */
    /**
     * POST {id_customer, keys, status, response, type, compensation?, qty?} — décision pour des réclamations du panel absentes
     * de l'ERP (29.11.2026), par leur clé (CMP-…), une ou plusieurs (même décision).
     */
    #[Route('POST', '/ajax/franchise-complaints/external-decision')]
    public function ajaxExternalDecision()
    {
        $d = $this->getJson(Request::createFromGlobals());
        $keys = is_array($d['keys'] ?? null) ? $d['keys'] : preg_split('/[\s,;]+/', (string) ($d['keys'] ?? ''));
        $keys = array_values(array_unique(array_filter(array_map(fn($k) => strtoupper(trim((string) $k)), $keys))));
        if (!$keys || count($keys) > 20) {
            return $this->json(['message' => 'Podaj od 1 do 20 kluczy reklamacji (CMP-…).'], 422);
        }
        $idCustomer = (int) ($d['id_customer'] ?? 0);
        $status = (string) ($d['status'] ?? '');
        $response = trim((string) ($d['response'] ?? ''));
        if ($idCustomer <= 0 || !in_array($status, ['ACCEPTED', 'REJECTED'], true)) {
            return $this->json(['message' => 'Wybierz klienta i decyzję.'], 422);
        }
        if ($status === 'REJECTED' && mb_strlen($response) < 3) {
            return $this->json(['message' => 'Odrzucenie wymaga uzasadnienia (min. 3 znaki).'], 422);
        }
        if (mb_strlen($response) > 2000) {
            return $this->json(['message' => 'Odpowiedź jest za długa (max 2000 znaków).'], 422);
        }
        $product = ($d['type'] ?? 'PRODUCT') !== 'NON_PRODUCT';
        $qty = isset($d['qty']) && $d['qty'] !== '' && is_numeric($d['qty']) ? (float) $d['qty'] : null;
        $id = user('id');
        $results = [];
        foreach ($keys as $key) {
            try {
                $results[] = $this->complaintCollectorService->sendExternalDecision($idCustomer, $key, $status, $response, $product,
                    $d['compensation'] ?? null, $qty, $id ? (int) $id : null);
            } catch (\Throwable $e) {
                $results[] = ['key' => $key, 'sent' => false, 'code' => null,
                    'message' => 'Błąd wysyłania w ERP, numer błędu : ' . $this->reportDecisionFailure('external', 0, false, $e) . '.'];
            }
        }
        return $this->json(['results' => $results, 'sent' => count(array_filter($results, fn($r) => $r['sent']))]);
    }

    #[Route('POST', '/ajax/franchise-complaints/{id:\d+}/resend')]
    public function ajaxResendFranchiseComplaint($id)
    {
        $complaint = $this->complaintService->findComplaint((int) $id);
        if (!$complaint) {
            return $this->json(['message' => 'Nie znaleziono reklamacji.'], 404);
        }
        $status = (string) ($complaint['acceptance_status'] ?? '');
        if (!in_array($status, ['ACCEPTED', 'REJECTED', 'IN_REVIEW'], true)) {
            return $this->json(['message' => 'Najpierw podejmij decyzję — nowa reklamacja nie ma czego wysłać.'], 422);
        }

        $data = $this->getJson(Request::createFromGlobals());
        $shopQty = null;
        if (isset($data['shop_qty']) && $data['shop_qty'] !== '' && $data['shop_qty'] !== null) {
            $isProduct = ($complaint['complaint_type'] ?? 'PRODUCT') === 'PRODUCT';
            if (!$isProduct || $status !== 'ACCEPTED') {
                return $this->json(['message' => 'Ilość dla sklepu dotyczy tylko uznanej reklamacji produktowej.'], 422);
            }
            if (!is_numeric($data['shop_qty']) || (float) $data['shop_qty'] < 0) {
                return $this->json(['message' => 'Podaj poprawną ilość dla sklepu (>= 0).'], 422);
            }
            $shopQty = (float) $data['shop_qty'];
            $accepted = (float) ($complaint['accepted_quantity'] ?? 0);
            if ($shopQty > $accepted) {
                return $this->json(['message' => 'Ilość dla sklepu nie może przekroczyć ilości uznanej (' . $accepted . ' szt.).'], 422);
            }
        }

        $shop = $this->sendToShop((int) $id, $shopQty, $status, true);
        return $this->json(['resent' => true, 'shop' => $shop]);
    }

    /** GET ?ids=1,2,3 — état de l'envoi des décisions en file (au plus 100), relu par la liste tant qu'une décision attend. */
    #[Route('GET', '/ajax/franchise-complaints/delivery')]
    public function ajaxDeliveryStates()
    {
        if (!$this->access->canSee(user('id') ? (int) user('id') : null, '/franchise-complaints')) {
            return $this->json(['message' => 'Brak uprawnień.'], 403);
        }
        $response = $this->json(['states' => (object) $this->delivery->states(array_slice(explode(',', (string) ($_GET['ids'] ?? '')), 0, 100))]);
        $response->headers->set('Cache-Control', 'no-store');
        return $response;
    }

    public function ajaxUpdatePendingShipment($id)
    {
        $request = Request::createFromGlobals();
        $data = $this->getJson($request);

        if (empty($data)) {
            return $this->json(['message' => 'Brak danych wejściowych'], 400);
        }

        $success = $this->handleAction(function () use ($id, $data) {
            $this->complaintService->updatePendingShipment($id, $data);
            return true;
        }, default: false);

        return $this->handleAjaxResponse($success, 'Aktualizacja powiodła się', 'Nie udało się zaktualizować');
    }

    public function ajaxGetPickingList()
    {

        if (isset($_GET['shipping_date']) && !empty($_GET['shipping_date'])) {
            $shipping_date = $_GET['shipping_date'];
        } else {
            return $this->json(['message' => 'Brak daty wysyłki'], 400);
        }

        $resp = $this->handleAction(function () use ($shipping_date) {
            return $this->documentService->generatePickingListPDF($shipping_date);
        }, default: false);

        if (empty($resp['file_string'])) {
            return $this->fileError($resp, 'Nie udało się utworzyć listy pakowania.');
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

    public function ajaxGetShippingDocument($id)
    {
        $resp = $this->handleAction(function () use ($id) {
            return $this->documentService->generateShippingDocumentsPDF($id);
        }, default: false);

        if (empty($resp['file_string'])) {
            return $this->fileError($resp, 'Nie udało się utworzyć dokumentu wysyłki.');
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

    /** [363] Fenêtre de détail d'une réclamation (Reklamacje › Wykres). */
    public function ajaxDetail($id)
    {
        $d = $this->complaintService->detail((int) $id);
        if ($d === null) return $this->json(['message' => 'Nie znaleziono reklamacji'], 404);
        // [391] Montants seulement pour Finanse et CEO (règle [312]).
        $uid = user('id') ? (int) user('id') : null;
        return $this->json($this->access->seesOrderValues($uid) ? $d + ['values' => true] : ComplaintService::withoutAmounts($d));
    }

    public function ajaxGetPresignedUrl($id)
    {
        $link = $this->complaintCollectorService->getAttachmentPresigned($id);
        return $this->json($link);
    }

    public function ajaxGetComplaintsFromFranchise()
    {
        // « Pobierz nowe » (29.11.2026) : le rapport — reçues, entrées, déjà là, échecs et pourquoi.
        // Même passage, même verrou et même historique que l'import automatique.
        $collector = $this->syncStatus->collector();
        if ($collector['refuse']) return $this->json(['message' => $collector['text'] . ' ' . $collector['note']], 409);
        try {
            $run = $this->synchronization->complaints(user('id') ? (int) user('id') : null);
        } catch (\Throwable $e) {
            error_log(date('Y-m-d H:i:s') . ' [complaint_manual_collector] ' . $e->getMessage());
            return $this->json(['message' => 'Pobieranie reklamacji przerwane przez błąd serwera. Reklamacje już pobrane są zapisane.'], 500);
        }
        if (!empty($run['result']['busy'])) {
            return $this->json(['message' => 'Pobieranie reklamacji już trwa (automatyczne co 5 minut albo inny użytkownik) — odśwież stronę za minutę.', 'busy' => true], 409);
        }
        $report = $run['report'];
        return $this->json([
            'message' => ComplaintCollectorService::reportText($report),
            'problems' => !empty($report['failed']) || !empty($report['errors']),
            'report' => $report,
        ]);
    }

    /** Ostatnie pobranie reklamacji ze sklepów (page_components/synchronization_status) : liczniki i kody, bez danych połączeń. */
    public function ajaxSynchronizationStatus()
    {
        if (!$this->access->canSee(user('id') ? (int) user('id') : null, '/franchise-complaints')) {
            return $this->json(['message' => 'Brak uprawnień.'], 403);
        }
        $response = $this->json($this->syncStatus->latest('complaints_import'));
        $response->headers->set('Cache-Control', 'no-store');
        return $response;
    }
}