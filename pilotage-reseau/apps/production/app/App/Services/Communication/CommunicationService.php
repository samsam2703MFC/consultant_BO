<?php
namespace App\Services\Communication;

use App\Exceptions\CustomException;
use App\Repositories\Communication\CommunicationMessageRepository;
use App\Repositories\Communication\CommunicationMessageAttachmentRepository;
use App\Repositories\Communication\CommunicationIncomingMessageRepository;
use App\Repositories\Communication\CommunicationTemplateRepository;
use App\Repositories\Document\Proforma\ProformaRepository;
use App\Services\Document\InvoiceService;
use App\Services\Document\OrderShippingDifferenceService;
use App\Services\Document\ProformaService;
use App\Services\Document\WDTService;

class CommunicationService
{
    private const LANGUAGES = [
        'fr' => 'Francuski',
        'nl' => 'Niderlandzki',
        'pl' => 'Polski',
        'en' => 'Angielski',
    ];

    public const TEMPLATE_TYPES = [
        'invoice' => 'Faktura',
        'proforma' => 'Proforma',
        'wdt' => 'WDT',
        'delivery_difference' => 'Dokument różnic',
        'payment_reminder' => 'Przypomnienie',
        'payment_reminder_final' => 'Stanowcze przypomnienie',
        'proforma_payment_reminder' => 'Przypomnienie o płatności — proforma',
        'proforma_payment_reminder_final' => 'Stanowcze przypomnienie o płatności — proforma',
        'proforma_reminder_1' => 'Proforma : przypomnienie 1/5 — prośba o potwierdzenie płatności',
        'proforma_reminder_2' => 'Proforma : przypomnienie 2/5',
        'proforma_reminder_3' => 'Proforma : przypomnienie 3/5 — stanowcze',
        'proforma_reminder_4' => 'Proforma : przypomnienie 4/5 — pilne',
        'proforma_reminder_5' => 'Proforma : przypomnienie 5/5 — ostatnie',
        'order_confirmation' => 'Potwierdzenie zamówienia (automatyczne)',
        'delivery_planned' => 'Planowana dostawa (automatyczne)',
        'shipment_sent' => 'Wysyłka w drodze (automatyczne)',
        'delivery_details' => 'Informacja o dostawie : kierowca, pojazd, palety (Logistyka)',
        'delivery_details_sms' => 'SMS : informacja o dostawie (Logistyka)',
        'accounting_document' => 'Kopia dokumentu dla księgowości (automatyczne)',
        'sales_goal' => 'Cel obrotu franczyzobiorcy (zakupy × współczynnik, PDF)',
        'pallet_report' => 'Raport roczny palet klienta (Palety i faktury, PDF)',
        'price_list' => 'Nowy cennik klienta (automatyczne, po zmianie cen)',
        'price_change_notice' => 'Nowe ceny od daty : cennik od dnia zmiany (Asystent cen, X dni przed)',
        'monthly_report' => 'Raport miesięczny : podsumowanie sprzedaży i cel obrotu (automatyczne)',
        'management_report' => 'Raport miesięczny zarządu : rentowność, marża, reklamacje (PDF, wewnętrzny)',
        'buy_request' => 'Zakupy tygodnia : zapytanie ofertowe do dostawcy (pozycje, warunki, link do cen)',
        'shipment_shortage' => 'Przeprosiny za braki w dostawie (Wyślij dzień : produkty zamówione, a niezaładowane ; Logistyka)',
        'shipment_notice' => 'Wysyłka zamówienia : e-mail z WZ dla klienta spoza sieci (Wyślij dzień ; Logistyka)',
    ];

    /** Źródła wiadomości bez załącznika PDF (przeprosiny za braki : sama treść). */
    private const SOURCES_WITHOUT_PDF = ['shortage'];

    public function __construct(
        private CommunicationTemplateRepository $templates,
        private CommunicationMessageRepository $messages,
        private PaymentReminderContextService $contexts,
        private ProformaEmailContextService $proformaContexts,
        private DocumentEmailContextService $documentContexts,
        private TemplateRenderer $renderer,
        private EmailAccountService $emailAccounts,
        private ProformaService $proformas,
        private InvoiceService $invoices,
        private WDTService $wdts,
        private OrderShippingDifferenceService $differences,
        private ProformaRepository $proformaRepository,
        private CommunicationMessageAttachmentRepository $attachments,
        private CommunicationIncomingMessageRepository $incoming,
        private SalesGoalEmailContextService $salesGoalContexts,
        private \App\Services\Client\SalesGoalPdfService $salesGoalPdf,
        private ShipmentShortageEmailContextService $shortageContexts,
        private \App\Services\Shipping\PalletReportService $palletReport
    ) {}

    public function templates(): array { return $this->templates->getAllForManagement(); }
    public function selectableDifferences(): array
    {
        return array_values(array_filter($this->contexts->selectableDifferences(), static fn(array $row): bool => (float) ($row['difference_amount'] ?? 0) > 0));
    }
    /** Poziom przypomnienia proformy => dni od daty proformy, od których jest zalecany. */
    public const PROFORMA_REMINDER_DAYS = [1 => 3, 2 => 7, 3 => 14, 4 => 21, 5 => 30];

    /** Nieopłacone proformy z poziomem wysłanych przypomnień i następnym zalecanym (1–5). */
    public function selectableUnpaidProformas(?string $today = null): array
    {
        $today ??= date('Y-m-d');
        $rows = $this->proformaRepository->getUnpaidForReminder();
        $sent = $this->messages->proformaReminderLevels(array_column($rows, 'id'));
        foreach ($rows as &$row) {
            $days = (int) floor((strtotime($today) - strtotime((string) $row['established_date'])) / 86400);
            $level = $sent[(int) $row['id']]['level'] ?? 0;
            $next = $level < 5 ? $level + 1 : null;
            $row += ['days' => $days, 'level' => $level, 'last_reminder_at' => $sent[(int) $row['id']]['last_at'] ?? null,
                'next_level' => $next, 'due' => $next !== null && $days >= self::PROFORMA_REMINDER_DAYS[$next]];
        }
        unset($row);
        return $rows;
    }
    public function languages(): array { return self::LANGUAGES; }
    public function templateTypes(): array { return self::TEMPLATE_TYPES; }

    public function saveTemplate(array $data, ?int $id, ?string $author): bool
    {
        foreach (['template_type', 'language_code', 'name', 'subject_template', 'body_template'] as $key) if (trim((string)($data[$key] ?? '')) === '') throw new CustomException('Uzupełnij pole: ' . $key, 'errors', 422);
        if (!array_key_exists($data['language_code'], self::LANGUAGES)) throw new CustomException('Nieprawidłowy język szablonu.', 'errors', 422);
        if (!array_key_exists($data['template_type'], self::TEMPLATE_TYPES)) throw new CustomException('Nieprawidłowy typ szablonu.', 'errors', 422);
        $payload = [
            'template_type' => $data['template_type'], 'language_code' => $data['language_code'], 'name' => $data['name'],
            'subject_template' => $data['subject_template'], 'body_template' => $data['body_template'], 'is_active' => !empty($data['is_active']),
            'is_default' => !empty($data['is_default']), 'created_by' => $author
        ];
        if ($id !== null) return $this->templates->updateTemplate($id, $payload);
        return (bool)$this->templates->insert($payload);
    }

    public function composeReminder(int $differenceId, string $type, string $language = 'fr'): array
    {
        if (!in_array($type, ['payment_reminder', 'payment_reminder_final'], true)) throw new CustomException('Nieprawidłowy typ przypomnienia.', 'errors', 422);
        if (!array_key_exists($language, self::LANGUAGES)) throw new CustomException('Nieprawidłowy język szablonu.', 'errors', 422);
        $template = $this->templates->getDefault($type, $language);
        if (!$template) throw new CustomException('Brak aktywnego szablonu dla wybranego przypomnienia.', 'errors', 404);
        $context = $this->contexts->forDifference($differenceId);
        return array_merge($context, ['template' => $template, 'message_type' => $type,
            'subject' => $this->renderer->render($template['subject_template'], $context['variables']),
            'body' => $this->renderer->render($template['body_template'], $context['variables'])]);
    }

    public function prepareProformaComposer(int $proformaId): array
    {
        return $this->prepareComposer('proforma', $proformaId, 'proforma');
    }

    public function prepareComposer(string $source, int $sourceId, string $messageType, array $params = []): array
    {
        $context = $this->contextFor($source, $sourceId, $params, $messageType);
        if (!array_key_exists($messageType, self::TEMPLATE_TYPES)) {
            throw new CustomException('Nieprawidłowy typ wiadomości.', 'errors', 422);
        }
        $this->assertReminderEligibility($source, $messageType, $context);
        $templates = [];

        foreach ($this->templates->getActiveForType($messageType) ?: [] as $template) {
            try {
                $templates[] = array_merge($template, [
                    'subject' => $this->renderer->render($template['subject_template'], $context['variables']),
                    'body' => $this->renderer->render($template['body_template'], $context['variables']),
                    'render_error' => null,
                ]);
            } catch (CustomException $exception) {
                $templates[] = array_merge($template, [
                    'subject' => '',
                    'body' => '',
                    'render_error' => $exception->getMessage(),
                ]);
            }
        }

        $labels = [
            'invoice' => 'Faktura', 'wdt' => 'WDT', 'proforma' => 'Proforma',
            'payment_reminder' => 'Przypomnienie o płatności',
            'payment_reminder_final' => 'Stanowcze przypomnienie',
            'proforma_payment_reminder' => 'Przypomnienie o płatności za proformę',
            'proforma_payment_reminder_final' => 'Stanowcze przypomnienie za proformę',
            'proforma_reminder_1' => 'Przypomnienie proformy 1/5', 'proforma_reminder_2' => 'Przypomnienie proformy 2/5', 'proforma_reminder_3' => 'Przypomnienie proformy 3/5',
            'proforma_reminder_4' => 'Przypomnienie proformy 4/5', 'proforma_reminder_5' => 'Przypomnienie proformy 5/5',
            'sales_goal' => 'Cel obrotu (franczyza)',
            'shipment_shortage' => 'Przeprosiny za braki w dostawie',
            'pallet_report' => 'Raport roczny palet',
        ];
        return array_merge($context, ['templates' => $templates, 'message_type' => $messageType, 'message_type_label' => $labels[$messageType] ?? 'Wiadomość']);
    }

    public function saveDraft(array $data, ?string $author): int
    {
        $composed = $this->composeReminder((int)$data['difference_id'], $data['message_type'], $data['language_code'] ?? 'fr');
        $subject = trim((string)($data['subject'] ?? $composed['subject']));
        $body = trim((string)($data['body'] ?? $composed['body']));
        $recipient = trim((string)($data['recipient_email'] ?? $composed['recipient_email']));
        if ($subject === '' || $body === '' || $recipient === '') throw new CustomException('Temat, treść i adres odbiorcy są wymagane.', 'errors', 422);
        $id = $this->messages->insert([
            'message_type' => $composed['message_type'], 'template_id' => $composed['template']['id'], 'template_version' => $composed['template']['version'],
            'id_customer' => $composed['id_customer'], 'id_difference' => $composed['id_difference'], 'id_wdt' => $composed['id_wdt'],
            'recipient_email' => $recipient, 'subject_text' => $subject, 'body_text' => $body,
            'variables_json' => json_encode($composed['variables'], JSON_UNESCAPED_UNICODE),
            'was_edited' => $subject !== $composed['subject'] || $body !== $composed['body'], 'status' => 'draft', 'created_by' => $author
        ]);
        return (int)$id;
    }

    /** Saves an immutable copy of the composed proforma. Queueing is deliberately separate from SMTP delivery. */
    public function saveProformaMessage(int $proformaId, array $data, ?string $author): array
    {
        return $this->saveMessage('proforma', $proformaId, 'proforma', $data, $author);
    }

    /** Saves a document/reminder snapshot and optionally queues it for SMTP delivery. */
    public function saveMessage(string $source, int $sourceId, string $messageType, array $data, ?string $author, array $params = []): array
    {
        $context = $this->contextFor($source, $sourceId, $params, $messageType);
        $this->assertReminderEligibility($source, $messageType, $context);
        $templateId = filter_var($data['template_id'] ?? null, FILTER_VALIDATE_INT);
        $template = $templateId ? $this->templates->first(['id' => $templateId, 'template_type' => $messageType, 'is_active' => 1]) : [];
        if ($template === []) throw new CustomException('Wybierz aktywny szablon odpowiedniego typu.', 'errors', 422);

        $defaultSubject = $this->renderer->render($template['subject_template'], $context['variables']);
        $defaultBody = $this->renderer->render($template['body_template'], $context['variables']);
        $recipient = trim((string)($data['recipient_email'] ?? ''));
        $subject = trim((string)($data['subject'] ?? ''));
        $body = trim((string)($data['body'] ?? ''));
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) throw new CustomException('Podaj prawidłowy adres odbiorcy.', 'errors', 422);
        if ($subject === '' || $body === '') throw new CustomException('Temat i treść wiadomości są wymagane.', 'errors', 422);

        $action = ($data['action'] ?? 'queue') === 'draft' ? 'draft' : 'queue';
        $account = $this->emailAccounts->forMessageType($messageType); // [341] adresse de l'usage
        if ($action === 'queue' && $account === []) throw new CustomException('Przed przekazaniem wiadomości do wysyłki skonfiguruj aktywne konto e-mail.', 'errors', 422);

        $domain = $account !== [] && str_contains($account['from_email'], '@') ? substr(strrchr($account['from_email'], '@'), 1) : 'localhost';
        $messageId = '<slfood-' . bin2hex(random_bytes(16)) . '@' . $domain . '>';
        $messageIdDb = $this->messages->insert([
            'message_type' => $messageType,
            'template_id' => $template['id'],
            'template_version' => $template['version'],
            'id_customer' => $context['id_customer'],
            'id_proforma' => $context['id_proforma'] ?? null,
            'id_invoice' => $context['id_invoice'] ?? null,
            'id_wdt' => $context['id_wdt'] ?? null,
            'id_difference' => $context['id_difference'] ?? null,
            'id_email_account' => $account['id'] ?? null,
            'recipient_email' => $recipient,
            'sender_email' => $account['from_email'] ?? null,
            'reply_to_email' => $account['reply_to_email'] ?? null,
            'subject_text' => $subject,
            'body_text' => $body,
            'variables_json' => json_encode($context['variables'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'was_edited' => $subject !== $defaultSubject || $body !== $defaultBody || $recipient !== $context['recipient_email'],
            'status' => $action === 'queue' ? 'queued' : 'draft',
            'message_id_header' => $messageId,
            'created_by' => $author,
            'queued_at' => $action === 'queue' ? date('Y-m-d H:i:s') : null,
            'next_try_at' => $action === 'queue' ? date('Y-m-d H:i:s') : null,
        ]);
        $id = (int) $messageIdDb;
        if (in_array($source, self::SOURCES_WITHOUT_PDF, true)) return ['id' => $id, 'status' => $action === 'queue' ? 'queued' : 'draft'];
        try {
            $pdf = $this->generateSourcePdf($source, $sourceId, $params);
            $content = (string)($pdf['file_string'] ?? '');
            if (!str_starts_with(ltrim($content), '%PDF')) throw new \RuntimeException('Generator dokumentu nie zwrócił prawidłowego pliku PDF.');
            $this->attachments->insert([
                'id_message' => $id,
                'filename' => (string)($pdf['filename'] ?? ('DOKUMENT_' . $context['document']['number'] . '.pdf')),
                'mime_type' => 'application/pdf',
                'content_sha256' => hash('sha256', $content),
                'content' => $content,
            ]);
        } catch (\Throwable $e) {
            $this->messages->update($id, ['status' => 'failed', 'error_message' => $e->getMessage()]);
            throw new CustomException('Nie udało się przygotować załącznika PDF: ' . $e->getMessage(), 'errors', 500);
        }
        return ['id' => $id, 'status' => $action === 'queue' ? 'queued' : 'draft'];
    }

    /**
     * Rappel de proforma mis en file sans relecture (P5, PaymentReminderAutoService) : modèle par défaut du niveau dans
     * la langue du client (sinon français), destinataire de la fiche client, PDF joint — le même message que le
     * formulaire, avec $author pour le reconnaître.
     */
    public function queueProformaReminder(int $proformaId, int $level, string $author): array
    {
        if ($level < 1 || $level > 5) throw new CustomException('Nieprawidłowy poziom przypomnienia.', 'errors', 422);
        $type = 'proforma_reminder_' . $level;
        $context = $this->proformaContexts->forProforma($proformaId, true);
        $template = $this->templates->getDefault($type, (string) ($context['language'] ?? 'fr')) ?: $this->templates->getDefault($type, 'fr');
        if ($template === []) throw new CustomException('Brak aktywnego szablonu przypomnienia ' . $level . '/5.', 'errors', 404);
        if (!filter_var($context['recipient_email'], FILTER_VALIDATE_EMAIL)) throw new CustomException('Brak adresu e-mail klienta (księgowość, szef, handlowiec).', 'errors', 422);
        return $this->saveMessage('proforma', $proformaId, $type, [
            'template_id' => $template['id'], 'recipient_email' => $context['recipient_email'], 'action' => 'queue',
            'subject' => $this->renderer->render($template['subject_template'], $context['variables']),
            'body' => $this->renderer->render($template['body_template'], $context['variables']),
        ], $author);
    }

    public function messages(): array { return $this->messages->recent(); }

    /** @param list<string> $hidden rodzaje niewidoczne dla tej osoby : odpowiedź jak przy braku wiadomości */
    public function message(int $id, array $hidden = []): array
    {
        $message = $this->messages->find($id);
        if ($message === [] || in_array($message['message_type'], $hidden, true)) throw new CustomException('Nie znaleziono wiadomości.', 'errors', 404);
        $message['incoming'] = $this->incoming->forMessage($id);
        $message['attachments'] = $this->attachments->metadataForMessage($id);
        return $message;
    }

    private function contextFor(string $source, int $sourceId, array $params = [], string $messageType = ''): array
    {
        return match ($source) {
            'sales_goal' => $this->salesGoalContexts->forCustomer($sourceId, (string) ($params['month'] ?? ''), (string) ($params['source'] ?? 'wdt')),
            'pallet_report' => $this->palletReport->email($sourceId, (int) ($params['year'] ?? 0)),
            'proforma' => $this->proformaContexts->forProforma($sourceId, str_starts_with($messageType, 'proforma_reminder_') || str_starts_with($messageType, 'proforma_payment_reminder')),
            'invoice' => $this->documentContexts->forInvoice($sourceId),
            'wdt' => $this->documentContexts->forWdt($sourceId),
            'difference' => $this->contexts->forDifference($sourceId),
            'shortage' => $this->shortageContexts->forCustomer($sourceId, (string) ($params['date'] ?? '')),
            default => throw new CustomException('Nieprawidłowe źródło dokumentu.', 'errors', 422),
        };
    }

    private function generateSourcePdf(string $source, int $sourceId, array $params = []): array
    {
        return match ($source) {
            'pallet_report' => $this->palletReport->pdf($sourceId, (int) ($params['year'] ?? 0)),
            'sales_goal' => $this->salesGoalPdf->generate($sourceId, (string) ($params['month'] ?? ''), (string) ($params['source'] ?? 'wdt')),
            'proforma' => $this->proformas->generateDocumentPDF($sourceId),
            'invoice' => $this->invoices->generateDocumentPDF($sourceId),
            'wdt' => $this->wdts->generateDocumentPDF($sourceId),
            'difference' => $this->differences->generateDocumentPDF($sourceId),
            default => throw new CustomException('Nieprawidłowe źródło załącznika.', 'errors', 422),
        };
    }

    private function assertReminderEligibility(string $source, string $messageType, array $context): void
    {
        $differenceReminderTypes = ['payment_reminder', 'payment_reminder_final'];
        $proformaReminderTypes = ['proforma_payment_reminder', 'proforma_payment_reminder_final', 'proforma_reminder_1', 'proforma_reminder_2', 'proforma_reminder_3', 'proforma_reminder_4', 'proforma_reminder_5'];
        if (!in_array($messageType, array_merge($differenceReminderTypes, $proformaReminderTypes), true)) return;
        if (in_array($messageType, $differenceReminderTypes, true) && $source !== 'difference') {
            throw new CustomException('Szablon przypomnienia dokumentu różnic nie może zostać użyty dla proformy.', 'errors', 422);
        }
        if (in_array($messageType, $proformaReminderTypes, true) && $source !== 'proforma') {
            throw new CustomException('Szablon przypomnienia proformy może zostać użyty wyłącznie dla proformy.', 'errors', 422);
        }
        if ($source === 'proforma' && in_array($context['proforma_status'] ?? '', ['paid', 'cancelled', 'archived'], true)) {
            throw new CustomException('Nie można wysłać przypomnienia dla opłaconej, anulowanej lub zarchiwizowanej proformy.', 'errors', 422);
        }
        if ($source === 'difference' && (float) ($context['difference_amount'] ?? 0) <= 0) {
            throw new CustomException('Przypomnienie można wysłać wyłącznie dla dodatniej dopłaty.', 'errors', 422);
        }
    }
}
