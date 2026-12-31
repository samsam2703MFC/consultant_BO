<?php
declare(strict_types=1);

namespace App\Services\Client;

use App\Repositories\Client\ClientMessageLogRepository;
use App\Services\Communication\CommunicationService;
use App\Services\Communication\MailDeliveryPolicy;

/**
 * [313] Historia wysyłek : wszystkie e-maile i SMS-y do klientów w jednej osi czasu (co, kiedy, do kogo, kto, status), filtr
 * klienta, kanału, okresu i statusu. [454] Jedyny dziennik (Komunikacja › Historia wiadomości) ; strona klienta prowadzi do
 * niego z filtrem klienta. Treść do podglądu ; tu tylko « Wyślij teraz » e-maila w kolejce, błędy obsługuje Stan wysyłek.
 */
final class ClientMessageLogService
{
    public const CHANNELS = ['' => 'E-maile i SMS', 'email' => 'Tylko e-maile', 'sms' => 'Tylko SMS'];
    public const PERIODS = ['3m' => 'Ostatnie 3 miesiące', '12m' => 'Ostatnie 12 miesięcy', 'all' => 'Wszystkie'];
    /** Status czytelny (słowo, nie kolor) — także filtr dziennika. */
    public const STATUSES = ['' => 'Wszystkie statusy', 'sent' => 'Wysłane', 'queued' => 'W kolejce', 'failed' => 'Błąd', 'logged' => 'Tylko zapis', 'cancelled' => 'Anulowane', 'draft' => 'Szkice'];
    private const LIMIT = 300;
    private const SMS_KINDS = ['delivery_notice' => 'Informacja o dostawie', 'payment_reminder' => 'Przypomnienie o płatności', 'hr_note' => 'Notatka HR', 'clock_reminder' => 'HR : brak wejścia (grafik)', 'test' => 'SMS próbny', 'other' => 'SMS'];
    private const EXTRA_KINDS = ['mailbox' => 'Poczta (wiadomość napisana)', 'task_reminder' => 'Przypomnienie zadania', 'supplier_order' => 'Zamówienie u dostawcy'];

    public function __construct(private ClientMessageLogRepository $repo) {}

    /** Historia wysyłek jednego klienta (strona klienta, gdy użytkownik nie widzi dziennika Komunikacji). */
    public function log(int $customerId, array $query): array
    {
        return $this->journal($customerId, $query);
    }

    /**
     * [454] Dziennik wysyłek — jedyny (audyt UX A-14) : e-maile (Komunikacja, automatyczne), Poczta i SMS, wszystkich klientów
     * albo jednego ($customerId), filtr kanału, okresu i statusu. Szkice tylko z filtrem « Szkice ». Błędy obsługuje Stan wysyłek.
     * $hidden : rodzaje e-maili, których ta osoba nie widzi (godziny pracowników).
     */
    public function journal(?int $customerId, array $query, array $hidden = []): array
    {
        $channel = array_key_exists((string) ($query['channel'] ?? ''), self::CHANNELS) ? (string) ($query['channel'] ?? '') : '';
        $period = array_key_exists((string) ($query['period'] ?? ''), self::PERIODS) ? (string) $query['period'] : ($customerId === null ? '3m' : '12m');
        $status = array_key_exists((string) ($query['status'] ?? ''), self::STATUSES) ? (string) ($query['status'] ?? '') : '';
        $since = ['3m' => date('Y-m-d', strtotime('-3 months')), '12m' => date('Y-m-d', strtotime('-12 months')), 'all' => null][$period];
        $drafts = $status === 'draft';

        $rows = [];
        if ($channel !== 'sms') $rows = array_merge($this->repo->emails($customerId, $since, self::LIMIT, $drafts, $hidden), $drafts ? [] : $this->repo->mailbox($customerId, $since, self::LIMIT));
        if ($channel !== 'email' && !$drafts) $rows = array_merge($rows, $this->repo->sms($customerId, $since, self::LIMIT));
        usort($rows, fn($a, $b) => strcmp((string) $b['at'], (string) $a['at']));

        $ids = [];
        foreach ($rows as $r) if (preg_match('/(?:^|:)(\d+)$/', (string) $r['author'], $m)) $ids[] = (int) $m[1];
        $names = $this->repo->userNames($ids);
        $out = array_map(fn($r) => $this->row($r, $names), $rows);
        if ($status !== '') $out = array_values(array_filter($out, fn($r) => $r['status'] === $status));
        $out = array_slice($out, 0, self::LIMIT);

        // Liczniki 30 dni (niezależnie od filtrów) : tylko dla jednego klienta.
        $counts = ['email' => 0, 'sms' => 0, 'failed' => 0, 'last' => null];
        if ($customerId !== null) {
            $month = date('Y-m-d', strtotime('-30 days'));
            $recent = array_merge($this->repo->emails($customerId, $month, 1000), $this->repo->mailbox($customerId, $month, 1000), $this->repo->sms($customerId, $month, 1000));
            foreach ($recent as $r) {
                $counts[$r['channel']]++;
                if ($r['status'] === 'failed') $counts['failed']++;
            }
            $counts['last'] = $out[0]['at'] ?? null;
        }

        return ['rows' => $out, 'counts' => $counts, 'limit' => self::LIMIT, 'channels' => self::CHANNELS, 'periods' => self::PERIODS, 'statuses' => self::STATUSES,
            'filters' => ['channel' => $channel, 'period' => $period, 'status' => $status, 'client' => $customerId]];
    }

    /** Klienci do filtra dziennika. */
    public function customers(): array
    {
        return $this->repo->customers();
    }

    private function row(array $r, array $names): array
    {
        $kind = (string) $r['kind'];
        $label = $r['channel'] === 'sms' ? (self::SMS_KINDS[$kind] ?? 'SMS') : (self::EXTRA_KINDS[$kind] ?? self::short(CommunicationService::TEMPLATE_TYPES[$kind] ?? $kind));
        // Status czytelny : e-mail « sent » w trybie testowym (LOG_ONLY / Poczta w log_only) = zapisany, nie wysłany.
        $test = $r['channel'] === 'email' && (MailDeliveryPolicy::isLogOnly((string) $r['provider_id']) || $r['provider_id'] === 'log_only');
        $status = match (true) {
            $r['status'] === 'draft' => 'draft',
            $r['status'] === 'failed' => 'failed',
            // [462] Przypomnienie anulowane : proforma opłacona, zanim wyszło.
            $r['status'] === 'cancelled' => 'cancelled',
            $test, $r['status'] === 'logged' => 'logged',
            in_array($r['status'], ['queued', 'processing'], true) => 'queued',
            default => 'sent',
        };
        $author = (string) ($r['author'] ?? '');
        if (preg_match('/(?:^|:)(\d+)$/', $author, $m) && isset($names[(int) $m[1]])) $author = $names[(int) $m[1]];
        elseif ($r['origin'] === 'system' && ($author === '' || preg_match('/^(cron|system|auto|migration|rule|dispatch)/i', $author))) $author = 'automatycznie';
        return ['channel' => $r['channel'], 'origin' => $r['origin'], 'id' => (int) $r['id'], 'kind' => $kind, 'label' => $label, 'recipient' => (string) $r['recipient'],
            'subject' => $r['subject'], 'body' => (string) $r['body'], 'status' => $status, 'error' => $r['error'], 'author' => $author ?: '—', 'at' => (string) $r['at'],
            'customer_id' => isset($r['customer_id']) ? (int) $r['customer_id'] : null, 'customer' => $r['customer'] ?? null,
            // E-mail z Komunikacji : szczegóły (kopia, załączniki, odpowiedzi) i « Wyślij teraz » dla czekającego w kolejce.
            'detail' => $r['channel'] === 'email' && $r['origin'] === 'system', 'send_now' => $r['channel'] === 'email' && $r['origin'] === 'system' && $r['status'] === 'queued'];
    }

    /** « Proforma : przypomnienie 1/5 — prośba… » → « Proforma : przypomnienie 1/5 ». */
    private static function short(string $label): string
    {
        return trim(preg_replace('/\s+(—|\().*$/u', '', $label) ?? $label);
    }
}
