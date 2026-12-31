<?php

namespace App\Repositories\Ksef;

use App\Core\Helpers\BaseRepository;

final class KsefSubmissionRepository extends BaseRepository
{
    /** Na tych statusach faktura jest (albo może być) w KSeF : bez zmian na WDT i bez drugiej wysyłki. */
    public const IN_KSEF = ['submitted', 'processing', 'uncertain', 'accepted'];
    /** Tyle prób pobrania UPO przyjętej faktury : 12 co 5 minut, potem co godzinę (półtora dnia) ; dalej uwaga na ekranie. */
    public const UPO_CHECKS = 48;
    private const UPO_CHECKS_QUICK = 12;

    protected string $table = 'ksef_submission';
    protected $allowedColumns = [
        'id_document_wdt', 'id_shipment_log', 'status', 'environment', 'invoice_xml', 'invoice_hash',
        'session_reference_number', 'invoice_reference_number', 'ksef_number', 'upo_xml',
        'error_code', 'error_message', 'submitted_by', 'submitted_at', 'resolved_at',
        'attempt', 'check_count', 'last_check_at', 'original_session_reference', 'remote_invoice_hash',
    ];

    public function findByShipmentId(int $shipmentId): array
    {
        return $this->first(['id_shipment_log' => $shipmentId]);
    }

    public function findByWdtId(int $wdtId): array
    {
        return $this->first(['id_document_wdt' => $wdtId]);
    }

    /**
     * Pozycje i ceny WDT zablokowane : faktura jest w prawdziwym KSeF albo na odpowiedź czeka. Odrzucona lub błędna wysyłka
     * nie blokuje (dokumentu nie ma w KSeF : do poprawy i ponownej wysyłki), próba w środowisku testowym też nie.
     * @param array<string,mixed> $submission
     */
    public static function locksDocument(array $submission): bool
    {
        return ($submission['environment'] ?? null) === 'production' && in_array($submission['status'] ?? null, self::IN_KSEF, true);
    }

    /** Dwa kliknięcia naraz : drugi INSERT odrzuca klucz unikalny, zostaje jeden wiersz. */
    public function createReady(int $shipmentId, int $wdtId, string $xml, string $environment): int
    {
        try {
            return (int) $this->insert([
                'id_shipment_log' => $shipmentId,
                'id_document_wdt' => $wdtId,
                'status' => 'ready',
                'environment' => $environment,
                'invoice_xml' => $xml,
                'invoice_hash' => hash('sha256', $xml),
            ]);
        } catch (\Throwable $e) {
            $row = $this->findByShipmentId($shipmentId);
            if ($row !== []) return (int) $row['id'];
            throw $e;
        }
    }

    /** Nowy XML wiersza « ready », który jeszcze nigdzie nie był wysłany. */
    public function replacePreparedXml(int $id, string $xml): bool
    {
        return $this->query("UPDATE ksef_submission SET invoice_xml = :xml, invoice_hash = :hash WHERE id = :id AND status = 'ready'",
            ['xml' => $xml, 'hash' => hash('sha256', $xml), 'id' => $id]) !== false;
    }

    /**
     * Nowa próba (po odrzuceniu, błędzie albo w innym środowisku) : poprzednia zapisana w n_ksef_attempt, wiersz wraca do
     * « ready ». false = ktoś inny zmienił wiersz w międzyczasie.
     * @param array<string,mixed> $row
     */
    public function newAttempt(array $row, string $xml, string $environment): bool
    {
        $own = !$this->db->inTransaction();
        if ($own) $this->db->beginTransaction();
        try {
            $cols = 'id_shipment_log, id_document_wdt, attempt, environment, status, invoice_xml, invoice_hash, session_reference_number, invoice_reference_number, ksef_number, upo_xml, error_code, error_message, submitted_at, resolved_at';
            $this->db->prepare("INSERT IGNORE INTO n_ksef_attempt (id_ksef_submission, {$cols}) SELECT id, {$cols} FROM ksef_submission WHERE id = ? AND status = ? AND attempt = ?")
                ->execute([(int) $row['id'], $row['status'], (int) $row['attempt']]);
            $up = $this->db->prepare("UPDATE ksef_submission SET status = 'ready', environment = ?, attempt = attempt + 1, invoice_xml = ?, invoice_hash = ?,
                    session_reference_number = NULL, invoice_reference_number = NULL, original_session_reference = NULL, remote_invoice_hash = NULL, ksef_number = NULL, upo_xml = NULL,
                    error_code = NULL, error_message = NULL, submitted_at = NULL, resolved_at = NULL, check_count = 0, last_check_at = NULL
                WHERE id = ? AND status = ? AND attempt = ?");
            $up->execute([$environment, $xml, hash('sha256', $xml), (int) $row['id'], $row['status'], (int) $row['attempt']]);
            if ($own) $this->db->commit();
            return $up->rowCount() === 1;
        } catch (\Throwable $e) {
            if ($own && $this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    /** Jedna wysyłka naraz : tylko jeden z równoczesnych wywołań przechodzi z « ready » do « submitted ». */
    public function claimForSending(int $id, string $xml, ?int $userId): bool
    {
        return $this->query("UPDATE ksef_submission SET status = 'submitted', submitted_at = :at, submitted_by = :user WHERE id = :id AND status = 'ready' AND invoice_hash = :hash",
            ['at' => date('Y-m-d H:i:s'), 'user' => $userId, 'id' => $id, 'hash' => hash('sha256', $xml)]) === 1;
    }

    /**
     * Zapis tylko wtedy, gdy wiersz jest nadal tą samą próbą w tym samym statusie (odświeżanie i nowa wysyłka mogą iść naraz).
     * @param array<string,mixed> $row @param array<string,mixed> $details
     */
    public function transition(array $row, string $status, array $details = []): bool
    {
        $set = ['status' => $status] + array_intersect_key($details, array_flip($this->allowedColumns));
        $sql = 'UPDATE ksef_submission SET ' . implode(', ', array_map(static fn(string $c): string => "`{$c}` = ?", array_keys($set))) . ' WHERE id = ? AND status = ? AND attempt = ?';
        $stmt = $this->db->prepare($sql);
        $stmt->execute([...array_values($set), (int) $row['id'], $row['status'], (int) $row['attempt']]);
        return $stmt->rowCount() === 1;
    }

    /**
     * Faktury do sprawdzenia w KSeF w danym środowisku (token drugiego środowiska ich nie widzi) : w toku, « do sprawdzenia »,
     * przyjęte bez UPO (do UPO_CHECKS prób). @return list<array<string,mixed>>
     */
    public function pendingForStatusRefresh(string $environment): array
    {
        $rows = $this->query("SELECT k.*, w.consignor_nip, w.doc_num FROM ksef_submission k INNER JOIN document_wdt w ON w.id = k.id_document_wdt
            WHERE k.environment = :env AND (k.status IN ('submitted', 'processing', 'uncertain')
                OR (k.status = 'accepted' AND k.upo_xml IS NULL AND k.check_count < :max AND (k.check_count < :quick OR k.last_check_at IS NULL OR k.last_check_at < :hour)
                    AND k.session_reference_number IS NOT NULL AND (k.invoice_reference_number IS NOT NULL OR k.original_session_reference IS NOT NULL)))
            ORDER BY k.id", ['env' => $environment, 'max' => self::UPO_CHECKS, 'quick' => self::UPO_CHECKS_QUICK, 'hour' => date('Y-m-d H:i:s', time() - 3600)]);
        return is_array($rows) ? $rows : [];
    }

    /** Inna wysyłka przyjęta pod tym numerem KSeF : numer WDT i dzień wysyłki ; null = żadna. */
    public function holderOfKsefNumber(string $ksefNumber, string $environment, int $exceptId): ?string
    {
        $rows = $this->query("SELECT CONCAT(w.doc_num, ' z ', DATE_FORMAT(sl.shipment_date, '%d.%m.%Y')) AS holder
            FROM ksef_submission k INNER JOIN document_wdt w ON w.id = k.id_document_wdt INNER JOIN shipment_log sl ON sl.id = k.id_shipment_log
            WHERE k.ksef_number = :number AND k.environment = :env AND k.status = 'accepted' AND k.id <> :id ORDER BY k.id LIMIT 1",
            ['number' => $ksefNumber, 'env' => $environment, 'id' => $exceptId]);
        return is_array($rows) ? ($rows[0]['holder'] ?? null) : null;
    }

    /**
     * Ten sam numer KSeF na kilku WDT (przed kontrolą duplikatów druga faktura dostawała numer pierwszej) : drugiej nie ma w KSeF.
     * @return list<array{ksef_number:string, documents:string}>
     */
    public function sharedKsefNumbers(): array
    {
        $rows = $this->query("SELECT k.ksef_number, GROUP_CONCAT(CONCAT(w.doc_num, ' (', DATE_FORMAT(w.invoiced_date, '%d.%m.%Y'), ')') ORDER BY k.id SEPARATOR ', ') AS documents
            FROM ksef_submission k INNER JOIN document_wdt w ON w.id = k.id_document_wdt
            WHERE k.status = 'accepted' AND k.environment = 'production' AND k.ksef_number IS NOT NULL AND k.ksef_number <> ''
            GROUP BY k.ksef_number HAVING COUNT(*) > 1 ORDER BY MAX(k.id) DESC LIMIT 20");
        return is_array($rows) ? $rows : [];
    }

    /** Dzień pierwszej faktury wysłanej do prawdziwego KSeF : wcześniejsze WDT nie podlegały KSeF. */
    public function productionSince(): ?string
    {
        $rows = $this->query("SELECT MIN(w.invoiced_date) AS d FROM ksef_submission k INNER JOIN document_wdt w ON w.id = k.id_document_wdt WHERE k.environment = 'production' AND k.status = 'accepted'");
        return is_array($rows) ? ($rows[0]['d'] ?? null) : null;
    }
}
