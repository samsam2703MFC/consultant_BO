<?php
namespace App\Controllers\Web\Communication;

use App\Core\Helpers\GlobalRegistry;
use App\Core\Web\BaseController;
use App\Services\Communication\CommunicationService;
use App\Services\Communication\EmailAccountService;
use App\Services\Communication\CommunicationEmailDeliveryWorker;
use Symfony\Component\HttpFoundation\Request;

class CommunicationController extends BaseController
{
    public function __construct(private CommunicationService $service, private EmailAccountService $emailAccounts, private CommunicationEmailDeliveryWorker $deliveryWorker,
                                private \App\Repositories\Client\ClientRepository $clients, private \App\Services\Communication\PaymentReminderAutoService $autoReminders,
                                private \App\Services\Communication\CommunicationImapSyncWorker $imapSync,
                                private \App\Services\Mail\PositionMailboxService $positionBoxes,
                                private \App\Services\Client\ClientMessageLogService $journal) {}
    private function author(): ?string { $user = GlobalRegistry::get('user'); return $user ? $user->getDisplayName() : null; }
    public function templates() { $this->view('communication/templates', ['templates' => $this->service->templates(), 'languages' => $this->service->languages(), 'templateTypes' => $this->service->templateTypes()]); }
    /** [341] Un compte d'envoi par usage : finance (accounting@), logistyka@, produkcja@. */
    public function emailSettings() { $this->view('communication/email-settings', ['accounts' => $this->emailAccounts->byPurpose(), 'purposes' => EmailAccountService::PURPOSES,
        'positions' => $this->emailAccounts->positions()]); }
    public function saveEmailSettings()
    {
        try {
            $this->emailAccounts->save($_POST);
            // [345] Skrzynka adresu od razu w Poczcie osób na wybranym stanowisku.
            try { $this->positionBoxes->provision(); } catch (\Throwable $e) { error_log('[mail] position boxes : ' . $e->getMessage()); }
            header('Location: ' . ROOT . '/communication/email-settings?saved=1'); exit;
        }
        catch (\Throwable $e) { $this->errors[] = $e->getMessage(); $this->emailSettings(); }
    }
    /** [341] « Pobierz odpowiedzi teraz » : odczyt skrzynek wszystkich aktywnych kont (jak cron co 5 minut). */
    public function syncEmailAccounts()
    {
        try {
            $r = $this->imapSync->syncActive(100);
            $lines = [];
            foreach ($r['accounts'] as $address => $a) $lines[] = $address . ' : ' . (isset($a['error']) ? 'błąd — ' . $a['error'] : 'nowe ' . $a['imported']);
            return $this->json(['message' => 'Pobrano nowych wiadomości : ' . $r['imported'] . '. ' . implode(' · ', $lines)]);
        } catch (\Throwable $e) { return $this->json(['message' => $e->getMessage()], 422); }
    }
    public function testEmailSettings()
    {
        try {
            $providerId = $this->emailAccounts->test((string)($_POST['recipient'] ?? ''), (string)($_POST['purpose'] ?? 'finance'));
            $message = \App\Services\Communication\MailDeliveryPolicy::isLogOnly($providerId)
                ? 'Tryb testowy (MAIL_DELIVERY_MODE=log_only): wiadomość nie została wysłana.'
                : 'Wiadomość testowa została przekazana do SMTP.';
            return $this->json(['message' => $message, 'provider_message_id' => $providerId]);
        }
        catch (\Throwable $e) { return $this->json(['message' => $e->getMessage()], 422); }
    }
    public function composeProforma(int $id)
    {
        $this->compose('proforma', $id, 'proforma', ROOT . '/proforma-documents');
    }
    public function composeInvoice(int $id) { $this->compose('invoice', $id, 'invoice', ROOT . '/invoice-documents'); }
    public function composeWdt(int $id) { $this->compose('wdt', $id, 'wdt', ROOT . '/shipments'); }
    /** Cel obrotu franczyzobiorcy (Strona klienta) : ?month=RRRR-MM&source=wdt|proforma, PDF w załączniku. */
    public function composeSalesGoal(int $id) { $this->compose('sales_goal', $id, 'sales_goal', ROOT . '/clients/' . $id . '/space?tab=goal', $this->salesGoalParams()); }
    /** Raport roczny palet klienta (Kontrola fakturowania palet) : ?year=RRRR, PDF raportu w załączniku. */
    public function composePalletReport(int $id) { $p = $this->palletReportParams(); $this->compose('pallet_report', $id, 'pallet_report', ROOT . '/audits/pallet-invoicing?id_customer=' . $id . '&year=' . $p['year'], $p); }
    /** Przeprosiny za braki w dostawie (Wyślij dzień, krok 2) : ?date=RRRR-MM-DD, bez PDF, z konta Logistyka. */
    public function composeShortage(int $id) { $p = $this->shortageParams(); $this->compose('shortage', $id, 'shipment_shortage', ROOT . '/shipping/wizard' . ($p['date'] !== '' ? '?date=' . $p['date'] : ''), $p); }
    public function composeReminderProforma(int $id) { $this->compose('proforma', $id, $this->proformaReminderType((string)($_GET['type'] ?? 'payment_reminder')), ROOT . '/communication/payment-reminders'); }
    public function composeReminderDifference(int $id) { $this->compose('difference', $id, $_GET['type'] ?? 'payment_reminder', ROOT . '/communication/payment-reminders'); }

    private function compose(string $source, int $id, string $messageType, string $backUrl, array $params = []): void
    {
        try {
            $prepared = $this->service->prepareComposer($source, $id, $messageType, $params);
            $query = $params ? '?' . http_build_query($params) : '';
            $prepared['document']['pdf_url'] = match ($source) {
                'sales_goal' => ROOT . '/ajax/clients/' . $id . '/space/goal.pdf' . $query,
                'proforma' => ROOT . '/ajax/proforma-documents/' . $id . '/document',
                'invoice' => ROOT . '/ajax/invoice-documents/' . $id . '/document',
                'wdt' => ROOT . '/ajax/wdt-documents/' . $id . '/document',
                'difference' => ROOT . '/ajax/difference-documents/' . $id . '/document',
                'pallet_report' => ROOT . '/audits/pallet-invoicing/report.pdf' . ($query !== '' ? $query . '&' : '?') . 'id_customer=' . $id,
                'shortage' => '', // bez załącznika
            };
            $savePath = match (true) {
                $source === 'proforma' && (in_array($messageType, ['proforma_payment_reminder', 'proforma_payment_reminder_final'], true) || str_starts_with($messageType, 'proforma_reminder_')) => 'reminder/proforma',
                // Dokument różnic (delivery_difference) i przypomnienia o dopłacie : ta sama trasa zapisu (dawniej brak trasy dla dokumentu).
                $source === 'difference' => 'reminder/difference',
                $source === 'sales_goal' => 'sales-goal',
                $source === 'pallet_report' => 'pallet-report',
                default => $source,
            };
            $this->view('communication/compose', array_merge($prepared, [
                'languages' => $this->service->languages(),
                // język z karty klienta (można zmienić w formularzu)
                'selected_language' => $_GET['language'] ?? $this->clients->communicationLang((int) ($prepared['id_customer'] ?? 0)),
                'back_url' => $backUrl,
                'queue_success_redirect' => match ($source) {
                    'proforma' => ROOT . '/proforma-documents',
                    'invoice' => ROOT . '/invoice-documents',
                    'wdt' => ROOT . '/shipments',
                    'sales_goal' => ROOT . '/clients/' . $id . '/space?tab=goal' . ($params ? '&' . http_build_query($params) : ''),
                    'shortage' => $backUrl,
                    default => ROOT . '/communication/payment-reminders',
                },
                'queue_success_redirect_label' => match ($source) {
                    'proforma' => 'Przejdź do przeglądu proform',
                    'invoice' => 'Przejdź do przeglądu faktur',
                    'wdt' => 'Przejdź do przeglądu wysyłek',
                    'sales_goal' => 'Wróć do strony klienta',
                    'shortage' => 'Wróć do « Wyślij dzień »',
                    default => 'Wróć do przypomnień płatności',
                },
                'save_endpoint' => ROOT . '/ajax/communication/compose/' . $savePath . '/' . $id . '?message_type=' . rawurlencode($messageType) . ($params ? '&' . http_build_query($params) : ''),
            ]));
        } catch (\Throwable $e) {
            $this->errors[] = $e->getMessage();
            $this->view('communication/compose', ['templates' => [], 'languages' => $this->service->languages(), 'message_type_label' => 'Wiadomość', 'back_url' => $backUrl]);
        }
    }
    public function saveProformaMessage(int $id)
    {
        return $this->saveMessage('proforma', $id, 'proforma');
    }
    public function saveInvoiceMessage(int $id) { return $this->saveMessage('invoice', $id, 'invoice'); }
    public function saveWdtMessage(int $id) { return $this->saveMessage('wdt', $id, 'wdt'); }
    public function saveSalesGoalMessage(int $id) { return $this->saveMessage('sales_goal', $id, 'sales_goal', $this->salesGoalParams()); }

    public function saveShortageMessage(int $id) { return $this->saveMessage('shortage', $id, 'shipment_shortage', $this->shortageParams()); }

    public function savePalletReportMessage(int $id) { return $this->saveMessage('pallet_report', $id, 'pallet_report', $this->palletReportParams()); }

    /** Rok raportu palet z adresu (?year=RRRR), domyślnie rok bieżący. */
    private function palletReportParams(): array
    {
        $year = (int) ($_GET['year'] ?? 0);
        $now = (int) date('Y');
        return ['year' => $year >= 2000 && $year <= $now + 1 ? $year : $now];
    }

    /** Dzień wysyłki z adresu (?date=RRRR-MM-DD), pusty gdy nieprawidłowy. */
    private function shortageParams(): array
    {
        $date = (string) ($_GET['date'] ?? '');
        $d = \DateTimeImmutable::createFromFormat('!Y-m-d', $date);
        return ['date' => $d && $d->format('Y-m-d') === $date ? $date : ''];
    }

    /** Miesiąc i źródło zakupów celu obrotu z adresu (?month=RRRR-MM&source=wdt|proforma). */
    private function salesGoalParams(): array
    {
        $month = preg_match('/^\d{4}-\d{2}$/', (string) ($_GET['month'] ?? '')) ? (string) $_GET['month'] : '';
        return ['month' => $month, 'source' => ($_GET['source'] ?? '') === 'proforma' ? 'proforma' : 'wdt'];
    }
    public function saveReminderProformaMessage(int $id) { return $this->saveMessage('proforma', $id, $this->proformaReminderType((string)($_GET['message_type'] ?? 'payment_reminder'))); }
    public function saveReminderDifferenceMessage(int $id) { return $this->saveMessage('difference', $id, $_GET['message_type'] ?? 'payment_reminder'); }

    private function saveMessage(string $source, int $id, string $messageType, array $params = [])
    {
        try {
            if (!in_array($messageType, ['invoice', 'wdt', 'proforma', 'payment_reminder', 'payment_reminder_final', 'proforma_payment_reminder', 'proforma_payment_reminder_final', 'sales_goal', 'shipment_shortage', 'pallet_report'], true)) throw new \InvalidArgumentException('Nieprawidłowy typ wiadomości.');
            $result = $this->service->saveMessage($source, $id, $messageType, Request::createFromGlobals()->request->all(), $this->author(), $params);
            return $this->json($result + ['message' => $result['status'] === 'queued' ? 'Wiadomość została dodana do kolejki wysyłki.' : 'Wiadomość została zapisana jako szkic.']);
        } catch (\Throwable $e) {
            return $this->json(['message' => $e->getMessage()], 422);
        }
    }
    /**
     * [454] Historia wiadomości = jedyny dziennik wysyłek (audyt UX A-14) : e-maile, Poczta i SMS wszystkich klientów,
     * ?client= (link ze strony klienta), kanał, okres, status. Błędy i kolejki obsługuje Stan wysyłek (/communication/outbox).
     */
    public function messages()
    {
        $client = ctype_digit((string) ($_GET['client'] ?? '')) ? (int) $_GET['client'] : null;
        $this->view('communication/messages', ['journal' => $this->journal->journal($client, $_GET), 'customers' => $this->journal->customers()]);
    }
    public function sendMessageNow(int $id)
    {
        try {
            $result = $this->deliveryWorker->processMessageNow($id);
            if ($result['status'] !== 'sent') return $this->json($result, 422);
            return $this->json($result);
        } catch (\Throwable $e) {
            return $this->json(['message' => $e->getMessage()], 422);
        }
    }
    public function message(int $id)
    {
        try { $this->view('communication/message', ['message' => $this->service->message($id)]); }
        catch (\Throwable $e) { $this->errors[] = $e->getMessage(); $this->messages(); }
    }
    public function saveTemplate(?int $id = null)
    {
        try {
            $postedId = isset($_POST['template_id']) && ctype_digit((string)$_POST['template_id']) ? (int)$_POST['template_id'] : null;
            $templateId = $id ?: $postedId;
            $this->service->saveTemplate($_POST, $templateId, $this->author());
            $status = $templateId ? 'updated' : 'created';
            header('Location: ' . ROOT . '/communication/templates?template_saved=' . $status);
            exit;
        } catch (\Throwable $e) {
            $this->errors[] = $e->getMessage();
            $this->templates();
        }
    }
    public function reminder()
    {
        // P5 : niveaux automatiques et aperçu de ce qui partirait (au niveau réglé, sinon pour 1–2 s'il était activé).
        $levels = $this->autoReminders->levels();
        $plan = $this->autoReminders->plan(null, $levels ?: \App\Services\Communication\PaymentReminderAutoService::MAX_LEVEL);
        $this->view('communication/reminder', ['differences' => $this->service->selectableDifferences(), 'proformas' => $this->service->selectableUnpaidProformas(), 'languages' => $this->service->languages(),
            'messages' => $this->service->messages(), 'auto_levels' => $levels, 'auto_plan' => $plan, 'auto_author' => \App\Services\Communication\PaymentReminderAutoService::AUTHOR]);
    }
    public function ajaxComposeReminder(int $idDifference) { try { return $this->json($this->service->composeReminder($idDifference, $_GET['type'] ?? 'payment_reminder', $_GET['language'] ?? 'fr')); } catch (\Throwable $e) { return $this->json(['message' => $e->getMessage()], 422); } }
    public function saveReminderDraft() { try { $id = $this->service->saveDraft(Request::createFromGlobals()->request->all(), $this->author()); return $this->json(['id' => $id, 'message' => 'Wiadomość zapisana w audycie jako szkic.']); } catch (\Throwable $e) { return $this->json(['message' => $e->getMessage()], 422); } }

    private function proformaReminderType(string $type): string
    {
        if (preg_match('/^proforma_reminder_[1-5]$/', $type)) return $type;
        return $type === 'payment_reminder_final' || $type === 'proforma_payment_reminder_final'
            ? 'proforma_payment_reminder_final'
            : 'proforma_payment_reminder';
    }
}
