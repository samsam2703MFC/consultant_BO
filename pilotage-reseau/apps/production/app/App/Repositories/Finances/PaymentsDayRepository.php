<?php
declare(strict_types=1);

namespace App\Repositories\Finances;

use App\Domain\Payments\ProformaBalance;
use App\Repositories\Workshop\WorkshopRepository;

/**
 * Płatności dnia [230] : wpłaty proform (data i kwota z wyciągu), przypomnienia wysłane w dniu, zakończenie kreatora.
 */
final class PaymentsDayRepository extends WorkshopRepository
{
    protected string $table = 'n_proforma_payment';

    /** Jedna wpłata = jeden wiersz ; $requestKey = klucz wysłania ekranu (ten sam klucz nie zapisze się drugi raz). */
    public function addPayment(int $proformaId, string $paidOn, ?float $amount, ?int $userId, ?string $requestKey = null): int
    {
        $this->db->prepare('INSERT INTO n_proforma_payment (id_proforma, paid_on, amount, recorded_by, recorded_at, request_key) VALUES (?, ?, ?, ?, NOW(), ?)')
            ->execute([$proformaId, $paidOn, $amount, $userId, $requestKey]);
        return (int) $this->db->lastInsertId();
    }

    public function requestRecorded(int $proformaId, string $requestKey): bool
    {
        return (bool) $this->all('SELECT 1 FROM n_proforma_payment WHERE request_key = ? AND id_proforma = ?', [$requestKey, $proformaId]);
    }

    /** Kwota netto proformy i suma wpłat ; null = proforma bez pozycji. @return array{total: float, paid: float}|null */
    public function amounts(int $proformaId): ?array
    {
        $r = $this->all('SELECT (SELECT ROUND(SUM(p.total_price_net), 2) FROM document_proforma_product p WHERE p.id_proforma = dp.id) AS total, '
            . ProformaBalance::paidSql('dp.id') . ' AS paid FROM document_proforma dp WHERE dp.id = ?', [$proformaId])[0] ?? null;
        return $r === null || $r['total'] === null ? null : ['total' => (float) $r['total'], 'paid' => (float) $r['paid']];
    }

    /** Wpłaty (bez cofniętych) podanych proform. @return array<int, list<array{id: int, paid_on: string, amount: ?float}>> */
    public function activePayments(array $proformaIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $proformaIds))));
        if (!$ids) return [];
        $in = implode(',', array_fill(0, count($ids), '?'));
        $out = [];
        foreach ($this->all("SELECT id, id_proforma, paid_on, amount FROM n_proforma_payment WHERE cancelled_at IS NULL AND id_proforma IN ({$in}) ORDER BY paid_on, id", $ids) as $r) {
            $out[(int) $r['id_proforma']][] = ['id' => (int) $r['id'], 'paid_on' => (string) $r['paid_on'], 'amount' => $r['amount'] !== null ? (float) $r['amount'] : null];
        }
        return $out;
    }

    public function payment(int $id): ?array
    {
        return $this->all('SELECT pp.id, pp.id_proforma, pp.paid_on, pp.amount, pp.cancelled_at, dp.doc_num FROM n_proforma_payment pp
            JOIN document_proforma dp ON dp.id = pp.id_proforma WHERE pp.id = ?', [$id])[0] ?? null;
    }

    /** « Cofnij wpłatę » : wiersz zostaje, przestaje się liczyć. false = już cofnięta. */
    public function cancelPayment(int $id, ?int $userId): bool
    {
        $s = $this->db->prepare('UPDATE n_proforma_payment SET cancelled_at = NOW(), cancelled_by = ? WHERE id = ? AND cancelled_at IS NULL');
        $s->execute([$userId, $id]);
        return $s->rowCount() === 1;
    }

    /** Nadpłacone proformy, których towar jeszcze nie wyjechał (po wysyłce nadpłatę pokazuje dokument różnic) ; ostatnia wpłata z 90 dni, suma wszystkich wpłat. */
    public function surpluses(string $day): array
    {
        return $this->all("SELECT x.* FROM (SELECT dp.id, dp.doc_num, dp.id_customer, c.company, MIN(pay.paid_on) AS paid_on, SUM(pay.amount) AS paid,
                (SELECT COALESCE(SUM(p.total_price_net), 0) FROM document_proforma_product p WHERE p.id_proforma = dp.id) AS total
            FROM n_proforma_payment pay JOIN document_proforma dp ON dp.id = pay.id_proforma JOIN customer c ON c.id = dp.id_customer
            WHERE pay.cancelled_at IS NULL AND LOWER(TRIM(dp.status)) = 'paid'
              AND NOT EXISTS (SELECT 1 FROM customer_order o JOIN shipment_log l ON l.id_wdt = o.id_wdt AND l.id_diff > 0 WHERE o.id_proforma = dp.id AND o.id_wdt > 0)
            GROUP BY dp.id, dp.doc_num, dp.id_customer, c.company HAVING MAX(pay.paid_on) >= DATE_SUB(?, INTERVAL 90 DAY)) x WHERE x.paid - x.total > 0.011 ORDER BY x.paid_on, x.id", [$day]);
    }

    /** Nowa proforma w miejsce anulowanej : wpłaty przechodzą na nową. @return int liczba wpłat */
    public function movePayments(int $fromProformaId, int $toProformaId): int
    {
        $s = $this->db->prepare('UPDATE n_proforma_payment SET id_proforma = ? WHERE id_proforma = ? AND cancelled_at IS NULL');
        $s->execute([$toProformaId, $fromProformaId]);
        return $s->rowCount();
    }

    /** Wpłaty zapisane w dniu (kreator) : proforma, klient, data i kwota. */
    public function paymentsRecorded(string $day): array
    {
        return $this->all(
            "SELECT pp.id, pp.id_proforma, pp.paid_on, pp.amount, dp.doc_num, dp.established_date, LOWER(TRIM(COALESCE(dp.status, 'issued'))) AS status, c.company
             FROM n_proforma_payment pp JOIN document_proforma dp ON dp.id = pp.id_proforma LEFT JOIN customer c ON c.id = dp.id_customer
             WHERE pp.recorded_at >= ? AND pp.recorded_at < DATE_ADD(?, INTERVAL 1 DAY) AND pp.cancelled_at IS NULL ORDER BY pp.recorded_at DESC, pp.id DESC",
            [$day, $day]
        );
    }

    /** Średnio dni od wystawienia do wpłaty (ostatnie 90 dni wpłat). */
    public function averageDaysToPay(string $day): ?float
    {
        $v = $this->all(
            'SELECT AVG(DATEDIFF(pp.paid_on, dp.established_date)) AS d FROM n_proforma_payment pp JOIN document_proforma dp ON dp.id = pp.id_proforma
             WHERE pp.paid_on > DATE_SUB(?, INTERVAL 90 DAY) AND pp.paid_on <= ? AND pp.paid_on >= dp.established_date AND pp.cancelled_at IS NULL',
            [$day, $day]
        )[0]['d'] ?? null;
        return $v === null ? null : round((float) $v, 1);
    }

    /** Przypomnienia proform wysłane w dniu (ręczne i automatyczne). */
    public function remindersSent(string $day): int
    {
        return (int) ($this->all(
            "SELECT COUNT(*) AS n FROM communication_message
             WHERE id_proforma IS NOT NULL AND (message_type LIKE 'proforma\\_reminder\\_%' OR message_type LIKE 'proforma\\_payment\\_reminder%')
               AND status NOT IN ('failed', 'cancelled', 'draft') AND created_at >= ? AND created_at < DATE_ADD(?, INTERVAL 1 DAY)",
            [$day, $day]
        )[0]['n'] ?? 0);
    }

    public function done(string $code, string $day): ?array
    {
        return $this->all('SELECT summary, done_at, done_by FROM n_wizard_done WHERE code = ? AND day = ?', [$code, $day])[0] ?? null;
    }

    public function markDone(string $code, string $day, string $summary, ?int $userId): void
    {
        $this->db->prepare(
            'INSERT INTO n_wizard_done (code, day, summary, done_by, done_at) VALUES (?, ?, ?, ?, NOW())
             ON DUPLICATE KEY UPDATE summary = VALUES(summary), done_by = VALUES(done_by), done_at = VALUES(done_at)'
        )->execute([$code, $day, mb_substr($summary, 0, 255), $userId]);
    }
}
