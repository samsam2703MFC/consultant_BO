<?php
declare(strict_types=1);

namespace App\Repositories\Complaint;

use App\Services\Client\Complaint\ComplaintUpdateMessage;
use PDO;

/**
 * File durable des décisions de réclamation (complaint_delivery_control + outbox « complaint.update », contrat 3 ; migration 293,
 * repris de ProductionApp). Une réclamation présente dans complaint_delivery_control ne part plus jamais en envoi direct.
 * Ordre des verrous : la réclamation, puis sa ligne de contrôle.
 */
class ComplaintDeliveryRepository
{
    public const PARAM = 'complaints.shop_queue';
    private const JSON = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
    private ?bool $ready = null;

    public function __construct(private PDO $db) {}

    /** Les nouvelles décisions entrent dans la file ? Non par défaut, ni sans la table. */
    public function enabled(): bool
    {
        if (!$this->ready()) { return false; }
        try {
            return trim((string) $this->sql('SELECT value FROM n_prod_param WHERE code = ?', [self::PARAM])->fetchColumn()) === '1';
        } catch (\PDOException) {
            return false;
        }
    }

    /** Envois automatiques ouverts (system.auto_send) ? Sinon la file attend. */
    public function sendingOpen(): bool
    {
        return \App\Core\AutoSend::enabled($this->db);
    }

    /** Ligne de contrôle, ou null : la réclamation part en envoi direct. */
    public function control(int $id, bool $lock = false): ?array
    {
        $row = null;
        if ($this->ready()) {
            $select = 'SELECT * FROM complaint_delivery_control WHERE complaint_id = ?';
            $row = $this->sql($select, [$id])->fetch(PDO::FETCH_ASSOC) ?: null;
            // Verrou seulement sur une ligne présente : sur une absente, deux premières décisions simultanées se bloqueraient.
            if ($row && $lock) { $row = $this->sql($select . ' FOR UPDATE', [$id])->fetch(PDO::FETCH_ASSOC) ?: null; }
        }
        // Ligne perdue alors qu'une décision est déjà passée par la file : surtout pas d'envoi direct.
        if (!$row && $this->sql('SELECT 1 FROM outbox WHERE dedup_key LIKE ? LIMIT 1', ['complaint.v3|' . $id . '|%'])->fetchColumn()) {
            throw new \LogicException('COMPLAINT_DELIVERY_CONTROL_UNAVAILABLE');
        }
        return $row;
    }

    public function lockComplaint(int $id): array
    {
        $this->requireTransaction();
        return $this->sql('SELECT * FROM complaint WHERE id = ? FOR UPDATE', [$id])->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    public function client(int $id): array
    {
        return $this->sql('SELECT * FROM customer WHERE id = ?', [$id])->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    /** Envoi de la décision en cours : ligne de l'outbox et son message, ou []. */
    public function latestJob(array $control): array
    {
        if (empty($control['latest_job_id'])) { return []; }
        $job = $this->sql('SELECT id, status, attempts, payload_json FROM outbox WHERE id = ?', [$control['latest_job_id']])->fetch(PDO::FETCH_ASSOC);
        return $job ? $job + ['payload' => json_decode((string) $job['payload_json'], true) ?: []] : [];
    }

    /** Met la décision en file, dans la transaction qui l'enregistre ; rend le numéro d'ordre (outbox.id, toujours croissant). */
    public function enqueue(int $id, array $payload): int
    {
        $this->requireTransaction();
        $this->sql("INSERT IGNORE INTO complaint_delivery_control (complaint_id, mode) VALUES (?, 'queued')", [$id]);
        $this->sql("INSERT INTO outbox (type, payload_json, status, dedup_key, attempts, next_try_at) VALUES ('complaint.update', ?, 'pending', ?, 0, NOW())",
            [json_encode($payload, self::JSON), 'complaint.v3|' . $id . '|' . $payload['delivery_event']]);
        $sequence = (int) $this->db->lastInsertId();
        if ($sequence <= 0) { throw new \LogicException('COMPLAINT_DELIVERY_INSERT_FAILED'); }
        $this->sql('UPDATE outbox SET payload_json = ? WHERE id = ?', [json_encode(['delivery_sequence' => $sequence] + $payload, self::JSON), $sequence]);
        $this->pointTo($id, $sequence);
        $this->sql('UPDATE complaint SET notified_at = NULL WHERE id = ?', [$id]); // cette décision-ci n'est pas encore à la boutique
        return $sequence;
    }

    /** Envoi de la décision en cours (null : la décision ne peut pas partir, l'envoi précédent ne vaut plus rien). */
    public function pointTo(int $id, ?int $job): void
    {
        $this->requireTransaction();
        $this->sql('UPDATE complaint_delivery_control SET latest_job_id = ?, updated_at = NOW() WHERE complaint_id = ?', [$job, $id]);
    }

    /** Reprise demandée à la main : la prochaine tentative n'attend plus. */
    public function hurry(int $job): void
    {
        $this->sql("UPDATE outbox SET next_try_at = NOW() WHERE id = ? AND status = 'pending'", [$job]);
    }

    /**
     * La boutique a confirmé cet envoi. Rien n'est noté si la décision a changé entre-temps : son propre envoi suit.
     */
    public function confirm(int $id, int $sequence, array $payload): bool
    {
        if ($this->db->inTransaction()) { throw new \LogicException('COMPLAINT_DELIVERY_TRANSACTION_UNAVAILABLE'); }
        $this->db->beginTransaction();
        try {
            $row = $this->lockComplaint($id);
            $control = $this->control($id, true);
            $confirmed = $row && $control && (int) $control['latest_job_id'] === $sequence
                && ComplaintUpdateMessage::forShop($row, (string) $payload['franchisee_uid']) === ComplaintUpdateMessage::snapshot($payload);
            if ($confirmed) {
                $this->sql('UPDATE complaint SET notified_at = NOW() WHERE id = ?', [$id]);
                $this->sql('UPDATE complaint_delivery_control SET delivered_job_id = ?, updated_at = NOW() WHERE complaint_id = ?', [$sequence, $id]);
            }
            $this->db->commit();
            return $confirmed;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) { $this->db->rollBack(); }
            throw $e;
        }
    }

    /**
     * État de l'envoi pour l'écran : pending (attend ou en cours), paused, failed (toutes les tentatives faites), delivered,
     * none (rien en route). Réclamations hors de la file : absentes.
     * @return array<int, array{state: string, attempts: int}>
     */
    public function states(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn($i) => $i > 0)));
        if (!$ids || !$this->ready()) { return []; }
        $rows = $this->sql('SELECT c.complaint_id, c.mode, c.latest_job_id, c.delivered_job_id, o.status, o.attempts
            FROM complaint_delivery_control c LEFT JOIN outbox o ON o.id = c.latest_job_id
            WHERE c.complaint_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids)->fetchAll(PDO::FETCH_ASSOC);
        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r['complaint_id']] = ['attempts' => (int) $r['attempts'], 'state' => match (true) {
                $r['mode'] !== 'queued' => 'paused',
                empty($r['latest_job_id']) => 'none',
                (string) $r['latest_job_id'] === (string) $r['delivered_job_id'] => 'delivered',
                in_array($r['status'], ['pending', 'processing'], true) => 'pending',
                $r['status'] === 'done' => 'none',
                default => 'failed',
            }];
        }
        return $out;
    }

    private function ready(): bool
    {
        return $this->ready ??= (bool) $this->sql("SELECT 1 FROM information_schema.TABLES
            WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'complaint_delivery_control'")->fetchColumn();
    }

    private function requireTransaction(): void
    {
        if (!$this->db->inTransaction()) { throw new \LogicException('COMPLAINT_DELIVERY_TRANSACTION_REQUIRED'); }
    }

    private function sql(string $query, array $params = []): \PDOStatement
    {
        $s = $this->db->prepare($query);
        if (!$s || !$s->execute($params)) { throw new \LogicException('COMPLAINT_DELIVERY_STORAGE_ERROR'); }
        return $s;
    }
}
