<?php
declare(strict_types=1);

namespace App\Services\Finances;

use App\Core\TransactionManager;
use App\Domain\Payments\ProformaBalance;
use App\Exceptions\CustomException;
use App\Repositories\Document\Proforma\ProformaPaidRepository;
use App\Repositories\Finances\PaymentsDayRepository;
use App\Repositories\Shipping\Difference\ShippingIssueRepository;
use App\Repositories\Workshop\AuditLogRepository;
use App\Services\Communication\CommunicationService;
use App\Services\Communication\PaymentReminderAutoService;
use App\Services\Document\DifferenceRebuildService;
use App\Services\Document\ProformaPaidService;
use App\Services\Document\ProformaService;
use App\Services\Shipping\ShippingIssueService;

/**
 * Kreator « Płatności dnia » [230] (Administracja, codziennie) — trzy kroki :
 *   1. Wpłaty : proformy niezapłacone (termin klienta, przypomnienia) → wpłata z datą i kwotą z wyciągu ; każda wpłata to
 *      osobny wiersz, proforma jest opłacona, gdy suma wpłat pokrywa jej kwotę, wcześniej widać, ile zostało ;
 *   2. Przypomnienia : te, na które przyszedł czas (poziom 1–5 po 3 / 7 / 14 / 21 / 30 dniach) ; poziomy objęte wysyłką
 *      automatyczną (ustawienie) wychodzą same, pozostałe — podgląd i « Wyślij » w kompozytorze ;
 *   3. Różnice dostaw : dopłaty i zwroty z kolejki różnic (decyzje na stronie różnic).
 * « Zakończ » zapisuje wynik dnia (n_wizard_done) — zadanie zalicza się samo (TaskWizards : payments_reviewed).
 */
final class PaymentsDayService
{
    public const CODE = 'payments_reviewed';
    private const MAX_BATCH = 100;

    public function __construct(
        private PaymentsDayRepository $repo,
        private CommunicationService $communication,
        private ProformaService $proformas,
        private PaymentReminderAutoService $auto,
        private ShippingIssueRepository $issues,
        private ProformaPaidRepository $states,
        private AuditLogRepository $log,
        private TransactionManager $tx,
        private PaymentTerms $terms,
        private DifferenceRebuildService $differences,
    ) {
    }

    public function data(string $day): array
    {
        $rows = $this->communication->selectableUnpaidProformas($day);
        $autoLevels = $this->auto->levels();
        $defaultTerms = $this->terms->defaultDays();
        $payments = $this->repo->activePayments(array_column(array_filter($rows, fn($r) => (float) $r['paid_amount'] > 0), 'id'));
        $unpaid = 0.0;
        $overdue = 0.0;
        $proformas = [];
        $reminders = [];
        foreach ($rows as $r) {
            $balance = round((float) $r['balance'], 2);
            $days = (int) $r['days'];
            $over = PaymentTerms::daysOver($r['established_date'], $r['payment_termin'], $defaultTerms, $day);
            $unpaid += $balance;
            if ($over > 0) $overdue += $balance;
            $p = ['id' => (int) $r['id'], 'number' => $r['doc_num'], 'date' => $r['established_date'], 'client' => $r['company'],
                'amount' => round((float) $r['total_price_net'], 2), 'paid' => (float) $r['paid_amount'], 'balance' => $balance, 'payments' => $payments[(int) $r['id']] ?? [],
                'days' => $days, 'due_on' => PaymentTerms::dueDate($r['established_date'], $r['payment_termin'], $defaultTerms), 'over' => $over,
                'level' => (int) $r['level'], 'last_reminder' => $r['last_reminder_at'] ? substr((string) $r['last_reminder_at'], 0, 10) : null,
                'next_level' => $r['next_level'], 'due' => (bool) $r['due'], 'due_today' => $r['next_level'] !== null && $days === (CommunicationService::PROFORMA_REMINDER_DAYS[$r['next_level']] ?? -1)];
            $proformas[] = $p;
            if ($p['due']) $reminders[] = $p + ['auto' => $p['next_level'] <= $autoLevels];
        }
        usort($proformas, fn($a, $b) => [$b['days'], $b['balance']] <=> [$a['days'], $a['balance']]);
        usort($reminders, fn($a, $b) => [$b['next_level'], $b['days']] <=> [$a['next_level'], $a['days']]);
        $paid = $this->repo->paymentsRecorded($day);
        $paidSum = array_sum(array_map(fn($p) => (float) ($p['amount'] ?? 0), $paid));
        $diffs = [];
        $outdated = $this->issues->outdatedLetters();
        foreach (['open', 'decided'] as $status) {
            foreach ($this->issues->list($status, null, 100) as $i) {
                $amount = $i['amount'] !== null ? round((float) $i['amount'], 2) : null;
                $diffs[] = ['id' => (int) $i['id'], 'source' => $i['source'], 'client' => $i['customer'], 'status' => $i['status'], 'decision' => $i['decision'],
                    'amount' => $amount, 'currency' => $i['currency'] ?: 'EUR', 'kind' => $i['source'] === 'delivery' ? 'delivery' : ($amount !== null && $amount < 0 ? 'refund' : 'extra'),
                    'opened_on' => $i['opened_on'], 'due_on' => $i['due_on'], 'owner' => $i['owner_name'], 'wdt' => $i['wdt_number'], 'reason' => $i['reason'],
                    'letter' => isset($outdated[(int) $i['id_difference']]) ? ShippingIssueService::outdatedText($outdated[(int) $i['id_difference']]) : null];
            }
        }
        foreach ($this->repo->surpluses($day) as $s) {
            $diffs[] = ['id' => (int) $s['id'], 'source' => 'surplus', 'client' => $s['company'], 'status' => 'open', 'decision' => null,
                'amount' => -round((float) $s['paid'] - (float) $s['total'], 2), 'currency' => 'EUR', 'kind' => 'surplus', 'opened_on' => $s['paid_on'], 'due_on' => null, 'owner' => null, 'wdt' => null,
                'reason' => 'Nadpłata ' . $s['doc_num'] . ' : zwrot albo zaliczenie na następne zamówienie ; po rozliczeniu cofnij wpłatę i zapisz właściwą kwotę'];
        }
        $done = $this->repo->done(self::CODE, $day);
        return [
            'day' => $day, 'proformas' => $proformas, 'reminders' => $reminders, 'auto_levels' => $autoLevels, 'differences' => $diffs,
            'paid_today' => array_map(fn($p) => ['id' => (int) $p['id_proforma'], 'payment_id' => (int) $p['id'], 'full' => $p['status'] === 'paid', 'number' => $p['doc_num'], 'client' => $p['company'], 'paid_on' => $p['paid_on'],
                'amount' => $p['amount'] !== null ? (float) $p['amount'] : null], $paid),
            'totals' => ['unpaid' => round($unpaid, 2), 'count' => count($proformas), 'overdue' => round($overdue, 2), 'paid_today' => round($paidSum, 2),
                'avg_days' => $this->repo->averageDaysToPay($day), 'reminders_due' => count($reminders), 'reminders_sent' => $this->repo->remindersSent($day),
                'extra' => count(array_filter($diffs, fn($d) => $d['kind'] === 'extra')), 'refund' => count(array_filter($diffs, fn($d) => in_array($d['kind'], ['refund', 'surplus'], true))),
                'delivery' => count(array_filter($diffs, fn($d) => $d['kind'] === 'delivery'))],
            'done' => $done ? ['summary' => $done['summary'], 'at' => substr((string) $done['done_at'], 11, 5)] : null,
            'default_terms' => $defaultTerms, 'reminder_days' => CommunicationService::PROFORMA_REMINDER_DAYS,
        ];
    }

    /**
     * Krok 1 : wpłaty — [{id, paid_on, amount, over?}] ; bez kwoty = wszystko, co zostało do zapłaty. Każda wpłata to osobny
     * wiersz (n_proforma_payment) ; proforma opłacona (ProformaService::markPaid) dopiero, gdy suma wpłat pokrywa jej kwotę.
     * Wpłata większa niż saldo tylko z « over » (potwierdzone na ekranie). $requestKey : ten sam klucz wysłany drugi raz
     * (podwójne kliknięcie, ponowienie po zerwanym połączeniu) nie zapisuje drugiej wpłaty.
     * @return array{paid:int, partial:array<int, float>, repeated:list<int>, failed:list<int>, errors:array<int, string>, sum:float} partial : id => zostało
     */
    public function markPaid(array $items, string $day, ?int $userId, ?string $requestKey = null): array
    {
        if ($requestKey !== null && !preg_match('/^[A-Za-z0-9-]{8,40}$/', $requestKey)) throw new CustomException('Nieprawidłowy klucz zapisu — odśwież stronę.', 'errors', 422);
        if (!$items) throw new CustomException('Zaznacz co najmniej jedną proformę.', 'errors', 422);
        if (count($items) > self::MAX_BATCH) throw new CustomException('Najwyżej ' . self::MAX_BATCH . ' proform naraz.', 'errors', 422);
        $clean = [];
        foreach (array_values($items) as $i => $it) {
            $id = is_array($it) ? ($it['id'] ?? null) : null;
            if (!is_int($id) || $id <= 0) throw new CustomException('Pozycja ' . ($i + 1) . ' : brak proformy.', 'errors', 422);
            $paidOn = is_array($it) && is_string($it['paid_on'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $it['paid_on']) ? $it['paid_on'] : $day;
            if ($paidOn > date('Y-m-d') || $paidOn < date('Y-m-d', strtotime($day . ' -400 days'))) throw new CustomException('Data wpłaty : nie w przyszłości i najwyżej rok wstecz.', 'errors', 422);
            $amount = $it['amount'] ?? null;
            if ($amount !== null && ((!is_int($amount) && !is_float($amount)) || $amount <= 0 || $amount > 10_000_000)) throw new CustomException('Kwota wpłaty musi być dodatnią liczbą.', 'errors', 422);
            $clean[$id] = ['paid_on' => $paidOn, 'amount' => $amount !== null ? round((float) $amount, 2) : null, 'over' => ($it['over'] ?? null) === true];
        }
        $out = ['paid' => 0, 'partial' => [], 'repeated' => [], 'failed' => [], 'errors' => [], 'sum' => 0.0];
        foreach ($clean as $id => $c) {
            try {
                $r = $this->tx->execute(fn(): array => $this->record($id, $c, $userId, $requestKey));
                if ($r['repeated']) { $out['repeated'][] = $id; continue; }
                if ($r['left'] === null) $out['paid']++; else $out['partial'][$id] = $r['left'];
                $out['sum'] += $r['amount'];
            } catch (\Throwable $e) {
                if (!$e instanceof CustomException) error_log('[payments-day] ' . $id . ' : ' . $e->getMessage());
                $out['failed'][] = $id;
                $out['errors'][$id] = ProformaPaidService::reason($e);
            }
        }
        $out['sum'] = round($out['sum'], 2);
        return $out;
    }

    /** Jedna wpłata w transakcji, proforma zablokowana. @return array{repeated: bool, left: ?float, amount: float} left : null = opłacona w całości */
    private function record(int $id, array $c, ?int $userId, ?string $requestKey): array
    {
        $row = $this->states->lockForPayment($id) ?? throw new CustomException('PROFORMA_NOT_FOUND', 'errors', 404);
        if ($requestKey !== null && $this->repo->requestRecorded($id, $requestKey)) return ['repeated' => true, 'left' => null, 'amount' => 0.0];
        $status = strtolower(trim((string) ($row['status'] ?? '')));
        if ($status === 'paid') throw new CustomException('już opłacona', 'errors', 409);
        if ($status === 'cancelled') throw new CustomException('CANCELLED_PROFORMA_CANNOT_BE_PAID', 'errors', 422);
        $a = $this->repo->amounts($id) ?? throw new CustomException('PROFORMA_PRODUCTS_NOT_FOUND', 'errors', 422);
        $b = ProformaBalance::of($a['total'], $a['paid']);
        if ($b['reverted']) {
            // « Opłacona » cofnięta wcześniej : nowa wpłata zastępuje zapisaną (jak dotąd), nie dodaje się do niej.
            foreach ($this->repo->activePayments([$id])[$id] ?? [] as $old) {
                $this->repo->cancelPayment($old['id'], $userId);
                $this->log->record($userId, 'cancel', 'proforma_payment', $old['id'], $old, ['replaced' => true, 'id_proforma' => $id], null);
            }
        }
        $amount = $c['amount'] ?? $b['balance'];
        if ($amount > $b['balance'] + ProformaBalance::TOLERANCE && !$c['over']) {
            throw new CustomException('wpłata większa niż zostało do zapłaty (' . number_format($b['balance'], 2, ',', ' ') . ' €) — popraw kwotę albo potwierdź', 'errors', 422);
        }
        $paymentId = $this->repo->addPayment($id, $c['paid_on'], $amount, $userId, $requestKey);
        $full = ProformaBalance::covers($a['total'], $b['paid'] + $amount);
        if ($full && !$this->proformas->markPaid($id)) throw new CustomException('PROFORMA_UPDATE_FAILED', 'errors', 500);
        // markPaid przelicza dokument różnic po pełnej wpłacie ; częściowa też zmienia kwotę, o którą prosimy klienta.
        if (!$full) $this->differences->afterPayment($id);
        $left = $full ? null : round($b['balance'] - $amount, 2);
        $this->log->record($userId, $full ? 'paid' : 'part_paid', 'proforma', $id, ['status' => $row['status'], 'paid' => $b['paid']],
            ['status' => $full ? 'paid' : $row['status'], 'source' => 'payments_day', 'payment' => $paymentId, 'amount' => $amount, 'left' => $left ?? 0.0], null);
        return ['repeated' => false, 'left' => $left, 'amount' => $amount];
    }

    /**
     * « Cofnij wpłatę » (pomyłka) : wpłata przestaje się liczyć, wiersz zostaje. Proforma opłacona wraca do « wystawiona »,
     * gdy pozostałe wpłaty nie pokrywają jej kwoty. @return array{message: string}
     */
    public function cancelPayment(int $paymentId, ?int $userId): array
    {
        return $this->tx->execute(function () use ($paymentId, $userId): array {
            $p = $this->repo->payment($paymentId) ?? throw new CustomException('Nie znaleziono wpłaty.', 'errors', 404);
            $id = (int) $p['id_proforma'];
            $row = $this->states->lockForPayment($id);
            if (!$this->repo->cancelPayment($paymentId, $userId)) throw new CustomException('Ta wpłata jest już cofnięta.', 'errors', 409);
            $a = $this->repo->amounts($id);
            $reopened = false;
            if ($row && strtolower(trim((string) $row['status'])) === 'paid' && $a !== null && !ProformaBalance::covers($a['total'], $a['paid'])) {
                $this->states->setStatus($id, 'issued');
                $reopened = true;
            }
            $this->differences->afterPayment($id);
            $this->log->record($userId, 'cancel', 'proforma_payment', $paymentId, ['paid_on' => $p['paid_on'], 'amount' => $p['amount'], 'status' => $row['status'] ?? null],
                ['id_proforma' => $id, 'reopened' => $reopened], null);
            $left = $a !== null ? number_format(max(0.0, $a['total'] - $a['paid']), 2, ',', ' ') . ' €' : null;
            return ['message' => 'Wpłata cofnięta (' . $p['doc_num'] . ').' . ($reopened ? ' Proforma znów czeka na zapłatę' . ($left ? ' : ' . $left : '') . '.' : '')];
        });
    }

    /** « Zakończ » (po kroku 3) : wynik dnia na karcie zadania. */
    public function finish(string $day, ?int $userId): array
    {
        $d = $this->data($day);
        $t = $d['totals'];
        $paid = count(array_unique(array_column(array_filter($d['paid_today'], fn($p) => $p['full']), 'id')));
        $partial = count(array_filter($d['paid_today'], fn($p) => !$p['full']));
        $summary = sprintf('%d %s%s · %d %s · należności %s €', $paid, self::pl($paid, 'opłacona', 'opłacone', 'opłaconych'),
            $partial ? ' · ' . $partial . ' ' . self::pl($partial, 'wpłata częściowa', 'wpłaty częściowe', 'wpłat częściowych') : '',
            $t['reminders_sent'], self::pl($t['reminders_sent'], 'przypomnienie', 'przypomnienia', 'przypomnień'), number_format($t['unpaid'], 0, ',', "\u{00A0}"));
        $this->repo->markDone(self::CODE, $day, $summary, $userId);
        return ['summary' => $summary];
    }

    private static function pl(int $n, string $one, string $few, string $many): string
    {
        return $n === 1 ? $one : (in_array($n % 10, [2, 3, 4], true) && !in_array($n % 100, [12, 13, 14], true) ? $few : $many);
    }
}
