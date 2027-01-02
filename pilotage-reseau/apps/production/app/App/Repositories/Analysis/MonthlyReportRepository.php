<?php
declare(strict_types=1);

namespace App\Repositories\Analysis;

use App\Repositories\Complaint\ComplaintRepository;
use App\Repositories\Workshop\WorkshopRepository;

/**
 * Dane raportu miesięcznego spoza rentowności : reklamacje (liczba, wartość przyjęta, przyczyny, produkty, klienci,
 * czas obsługi), niezgodności i nazwy klientów do sprzedaży. Wartość reklamacji = kartony rozpoczęte (przyjęte sztuki ÷ szt./kart., w górę) × cena kartonu z faktury (EUR) [362].
 */
final class MonthlyReportRepository extends WorkshopRepository
{
    protected string $table = 'complaint';

    /** Sumy reklamacji okresu. */
    public function complaintTotals(string $from, string $to): array
    {
        $row = $this->all(
            "SELECT COUNT(*) AS n,
                    SUM(acceptance_status = 'ACCEPTED') AS accepted, SUM(acceptance_status = 'REJECTED') AS rejected,
                    SUM(acceptance_status IN ('NEW', 'IN_REVIEW')) AS open,
                    SUM(complaint_type = 'PRODUCT') AS product, SUM(complaint_type = 'NON_PRODUCT') AS non_product,
                    COALESCE(SUM(CASE WHEN acceptance_status = 'ACCEPTED' THEN " . ComplaintRepository::valueSql('complaint', 'accepted_quantity') . " ELSE 0 END), 0) AS value,
                    AVG(TIMESTAMPDIFF(HOUR, reported_at, " . ComplaintRepository::decidedAtSql('complaint') . ") / 24) AS days_to_decision,
                    COUNT(" . ComplaintRepository::decidedAtSql('complaint') . ") AS dated
             FROM complaint WHERE reported_at >= ? AND reported_at < ? + INTERVAL 1 DAY",
            [$from, $to]
        )[0] ?? [];
        return [
            'count' => (int) ($row['n'] ?? 0), 'accepted' => (int) ($row['accepted'] ?? 0), 'rejected' => (int) ($row['rejected'] ?? 0),
            'open' => (int) ($row['open'] ?? 0), 'product' => (int) ($row['product'] ?? 0), 'non_product' => (int) ($row['non_product'] ?? 0),
            'value' => round((float) ($row['value'] ?? 0), 2),
            // Decyzje bez znanej daty (przyjęte przed migracją 314) : nie wchodzą do średniej, raport to mówi.
            'undated' => max(0, (int) ($row['accepted'] ?? 0) + (int) ($row['rejected'] ?? 0) - (int) ($row['dated'] ?? 0)),
            'days_to_decision' => isset($row['days_to_decision']) ? round((float) $row['days_to_decision'], 1) : null,
        ];
    }

    /** Reklamacje według przyczyny (klucz przyczyny). */
    public function complaintsByReason(string $from, string $to): array
    {
        return $this->all(
            "SELECT complaint_reason AS reason, COUNT(*) AS n,
                    COALESCE(SUM(CASE WHEN acceptance_status = 'ACCEPTED' THEN " . ComplaintRepository::valueSql('complaint', 'accepted_quantity') . " ELSE 0 END), 0) AS value
             FROM complaint WHERE reported_at >= ? AND reported_at < ? + INTERVAL 1 DAY
             GROUP BY complaint_reason ORDER BY n DESC, value DESC",
            [$from, $to]
        );
    }

    public function complaintsByProduct(string $from, string $to, int $limit = 8): array
    {
        return $this->all(
            "SELECT c.id_product, COALESCE(fp.name, '—') AS name, COUNT(*) AS n,
                    COALESCE(SUM(CASE WHEN c.acceptance_status = 'ACCEPTED' THEN " . ComplaintRepository::valueSql('c', 'accepted_quantity') . " ELSE 0 END), 0) AS value
             FROM complaint c LEFT JOIN final_product fp ON fp.id = c.id_product
             WHERE c.reported_at >= ? AND c.reported_at < ? + INTERVAL 1 DAY AND c.id_product IS NOT NULL
             GROUP BY c.id_product ORDER BY n DESC, value DESC LIMIT " . max(1, $limit),
            [$from, $to]
        );
    }

    public function complaintsByCustomer(string $from, string $to, int $limit = 8): array
    {
        return $this->all(
            "SELECT c.id_customer, COALESCE(NULLIF(TRIM(cu.company), ''), TRIM(CONCAT(cu.name, ' ', cu.surname)), '—') AS name, COUNT(*) AS n,
                    COALESCE(SUM(CASE WHEN c.acceptance_status = 'ACCEPTED' THEN " . ComplaintRepository::valueSql('c', 'accepted_quantity') . " ELSE 0 END), 0) AS value
             FROM complaint c LEFT JOIN customer cu ON cu.id = c.id_customer
             WHERE c.reported_at >= ? AND c.reported_at < ? + INTERVAL 1 DAY
             GROUP BY c.id_customer ORDER BY n DESC, value DESC LIMIT " . max(1, $limit),
            [$from, $to]
        );
    }

    /** Niezgodności okresu według źródła : liczba, krytyczne, koszt. */
    public function nonConformities(string $from, string $to): array
    {
        try {
            return $this->all(
                "SELECT source, COUNT(*) AS n, SUM(severity = 'critical') AS critical, SUM(status <> 'closed') AS open, COALESCE(SUM(cost_impact), 0) AS cost
                 FROM n_nc WHERE reported_at BETWEEN ? AND ? GROUP BY source ORDER BY n DESC",
                [$from, $to]
            );
        } catch (\PDOException) {
            return [];
        }
    }

    /** Reklamacje miesiąc po miesiącu (tabela roku) : [RRRR-MM => [n, value]]. */
    public function complaintsByMonth(string $from, string $to): array
    {
        $out = [];
        foreach ($this->all(
            "SELECT DATE_FORMAT(reported_at, '%Y-%m') AS ym, COUNT(*) AS n,
                    COALESCE(SUM(CASE WHEN acceptance_status = 'ACCEPTED' THEN " . ComplaintRepository::valueSql('complaint', 'accepted_quantity') . " ELSE 0 END), 0) AS value
             FROM complaint WHERE reported_at >= ? AND reported_at < ? + INTERVAL 1 DAY GROUP BY ym",
            [$from, $to]
        ) as $r) $out[$r['ym']] = ['n' => (int) $r['n'], 'value' => (float) $r['value']];
        return $out;
    }

    /**
     * Produkty w rozwoju (produkty testowe rodzaju « Produkt », nie zakończone) : status, ostatni etap z historii,
     * receptura, pokazany na tablecie. Najpierw ostatnio zmieniane.
     */
    /** Produkty w rozwoju (rodzaj « Produkt ») : etap (pomysł → wprowadzenie), testy z tabletu, ostatni etap z dziennika. */
    public function developmentProducts(): array
    {
        try {
            return $this->all(
                "SELECT tp.id, tp.name, tp.id_status, tp.id_recipe, tp.create_timestamp AS created_at, COALESCE(d.on_tablet, 0) AS on_tablet,
                        ch.create_timestamp AS stage_at, st.name AS stage, COALESCE(d.stage, CASE tp.id_status WHEN 2 THEN 'launch' ELSE 'idea' END) AS dev_stage,
                        (SELECT COUNT(*) FROM n_dev_trial tr WHERE tr.id_test_product = tp.id AND tr.status = 'done') AS trials_done,
                        (SELECT tr.result FROM n_dev_trial tr WHERE tr.id_test_product = tp.id AND tr.status = 'done' ORDER BY tr.trial_no DESC LIMIT 1) AS last_result,
                        (SELECT tr.done_at FROM n_dev_trial tr WHERE tr.id_test_product = tp.id AND tr.status = 'done' ORDER BY tr.trial_no DESC LIMIT 1) AS last_trial_at
                 FROM test_product tp
                 LEFT JOIN n_dev_product d ON d.id_test_product = tp.id
                 LEFT JOIN test_product_changelog ch ON ch.id = (SELECT c2.id FROM test_product_changelog c2 WHERE c2.id_test_product = tp.id ORDER BY c2.create_timestamp DESC, c2.id DESC LIMIT 1)
                 LEFT JOIN test_product_stage st ON st.id = ch.id_stage
                 WHERE tp.id_type = 1 AND tp.id_status IN (1, 2) AND COALESCE(d.stage, 'idea') NOT IN ('launched', 'stopped')
                 ORDER BY GREATEST(COALESCE(d.stage_changed_at, '1970-01-01'), COALESCE(ch.create_timestamp, tp.create_timestamp)) DESC, tp.id DESC"
            );
        } catch (\PDOException) {
            return [];
        }
    }

    /** Produkty wprowadzone w okresie : data wprowadzenia z karty kierownika produkcji, inaczej data utworzenia produktu. */
    public function launchedProducts(string $from, string $to): array
    {
        return $this->all(
            "SELECT fp.id, fp.name, fp.active, COALESCE(l.launch_date, DATE(fp.create_timestamp)) AS launched, l.decision
             FROM final_product fp LEFT JOIN n_mgr_launch l ON l.id_product = fp.id
             WHERE COALESCE(l.launch_date, DATE(fp.create_timestamp)) BETWEEN ? AND ?
             ORDER BY launched DESC, fp.name",
            [$from, $to]
        );
    }

    /** Czy wiadomość danego typu od autora (np. « monthly-report:2026-09 ») jest już w kolejce lub wysłana. */
    /** Mois de coûts fermé (calculateur de coûts : statut LOCKED) — condition de l'envoi automatique du rapport. */
    public function monthLocked(string $ym): bool
    {
        [$y, $m] = array_map('intval', explode('-', $ym));
        return (bool) $this->all("SELECT 1 FROM cost_month WHERE year = ? AND month = ? AND status = 'LOCKED' LIMIT 1", [$y, $m]);
    }

    public function alreadySent(string $type, string $author): bool
    {
        return (bool) $this->all(
            "SELECT 1 FROM communication_message WHERE message_type = ? AND created_by = ? AND status <> 'failed' LIMIT 1", [$type, $author]
        );
    }

    /** Ostatnie wysłane raporty (data, adres, status, autor). */
    public function sentHistory(string $type, int $limit = 8): array
    {
        return $this->all(
            "SELECT id, recipient_email, subject_text, status, created_by, created_at, sent_at FROM communication_message
             WHERE message_type = ? ORDER BY id DESC LIMIT " . max(1, $limit), [$type]
        );
    }

    /** @return array<int,string> nazwy klientów */
    public function customerNames(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (!$ids) return [];
        $in = implode(',', array_fill(0, count($ids), '?'));
        return array_column($this->all(
            "SELECT id, COALESCE(NULLIF(TRIM(company), ''), TRIM(CONCAT(name, ' ', surname))) AS name FROM customer WHERE id IN ({$in})", $ids
        ), 'name', 'id');
    }
}
