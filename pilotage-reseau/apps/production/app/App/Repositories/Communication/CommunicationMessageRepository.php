<?php
namespace App\Repositories\Communication;

use App\Core\Helpers\BaseRepository;

class CommunicationMessageRepository extends BaseRepository
{
    protected string $table = 'communication_message';
    protected $allowedColumns = ['message_type','template_id','template_version','id_customer','id_difference','id_wdt','id_proforma','id_invoice','id_email_account','recipient_email','sender_email','reply_to_email','subject_text','body_text','variables_json','was_edited','status','provider_message_id','message_id_header','error_message','created_by','queued_at','locked_at','locked_by','attempts','next_try_at','sent_at'];

    public function recent(): array
    {
        return $this->query('SELECT m.*, c.company FROM communication_message m LEFT JOIN customer c ON c.id = m.id_customer ORDER BY m.created_at DESC LIMIT 100');
    }

    /**
     * Przypomnienia proform już wysłane (lub w kolejce) : id proformy => [level, last_at].
     * proforma_reminder_N = poziom N ; dawne proforma_payment_reminder = 1, proforma_payment_reminder_final = 5.
     */
    /** Rappel automatique (auteur $author) déjà créé pour la proforma et ce type, quel que soit son statut : jamais deux fois. */
    public function autoReminderExists(int $proformaId, string $type, string $author): bool
    {
        return (bool) $this->query("SELECT 1 FROM communication_message WHERE id_proforma = :p AND message_type = :t AND created_by = :a LIMIT 1",
            ['p' => $proformaId, 't' => $type, 'a' => $author]);
    }

    public function proformaReminderLevels(array $proformaIds): array
    {
        $ids = array_values(array_filter(array_map('intval', $proformaIds)));
        if (!$ids) return [];
        $rows = $this->query("SELECT id_proforma, message_type, MAX(created_at) AS last_at FROM communication_message
                              WHERE id_proforma IN (" . implode(',', $ids) . ") AND (message_type LIKE 'proforma\\_reminder\\_%' OR message_type LIKE 'proforma\\_payment\\_reminder%')
                                AND status NOT IN ('failed', 'cancelled', 'draft')
                              GROUP BY id_proforma, message_type") ?: [];
        $out = [];
        foreach ($rows as $r) {
            $level = match (true) {
                (bool) preg_match('/^proforma_reminder_([1-5])$/', $r['message_type'], $m) => (int) $m[1],
                $r['message_type'] === 'proforma_payment_reminder_final' => 5,
                default => 1,
            };
            $id = (int) $r['id_proforma'];
            if (!isset($out[$id]) || $level > $out[$id]['level']) $out[$id] = ['level' => $level, 'last_at' => $r['last_at']];
        }
        return $out;
    }

    public function find(int $id): array
    {
        $rows = $this->query('SELECT m.*, c.company FROM communication_message m LEFT JOIN customer c ON c.id = m.id_customer WHERE m.id = :id LIMIT 1', ['id' => $id]);
        return $rows[0] ?? [];
    }

    public function findIdByHeader(string $messageId): ?int
    {
        $rows = $this->query('SELECT id FROM communication_message WHERE message_id_header = :header LIMIT 1', ['header' => $messageId]);
        return isset($rows[0]['id']) ? (int)$rows[0]['id'] : null;
    }

    public function queue(int $id): bool
    {
        return $this->executeStatement(
            "UPDATE communication_message SET status = 'queued', queued_at = NOW(), next_try_at = NOW(), error_message = NULL, locked_at = NULL, locked_by = NULL WHERE id = :id AND status = 'draft'",
            ['id' => $id]
        );
    }

    /** Atomically reserves one due message for a worker. */
    public function claimNext(string $workerId): array
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("SELECT * FROM communication_message WHERE status = 'queued' AND next_try_at <= NOW() ORDER BY next_try_at, id LIMIT 1 FOR UPDATE");
            $stmt->execute();
            $message = $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];
            if ($message === []) {
                $this->db->commit();
                return [];
            }
            $update = $this->db->prepare("UPDATE communication_message SET status = 'processing', locked_at = NOW(), locked_by = :worker, attempts = attempts + 1 WHERE id = :id");
            $update->execute(['worker' => $workerId, 'id' => $message['id']]);
            $message['attempts'] = (int)$message['attempts'] + 1;
            $message['status'] = 'processing';
            $this->db->commit();
            return $message;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    /** Atomically reserves one specific queued message for an immediate delivery attempt. */
    public function claimById(int $id, string $workerId): array
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare("SELECT * FROM communication_message WHERE id = :id AND status = 'queued' LIMIT 1 FOR UPDATE");
            $stmt->execute(['id' => $id]);
            $message = $stmt->fetch(\PDO::FETCH_ASSOC) ?: [];
            if ($message === []) {
                $this->db->commit();
                return [];
            }
            $update = $this->db->prepare("UPDATE communication_message SET status = 'processing', locked_at = NOW(), locked_by = :worker, attempts = attempts + 1 WHERE id = :id");
            $update->execute(['worker' => $workerId, 'id' => $id]);
            $message['attempts'] = (int)$message['attempts'] + 1;
            $message['status'] = 'processing';
            $this->db->commit();
            return $message;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    /** [462] Types des rappels de paiement d'une proforma (niveaux 1–5 et anciens types). */
    public const PROFORMA_REMINDER_SQL = "(message_type LIKE 'proforma\\_reminder\\_%' OR message_type LIKE 'proforma\\_payment\\_reminder%')";

    public static function isProformaReminder(string $type): bool
    {
        return (bool) preg_match('/^(proforma_reminder_|proforma_payment_reminder)/', $type);
    }

    /**
     * [462] Proforma opłacona (décision du 04.12.2026) : les rappels de paiement encore en file ne partent pas.
     * Statut « cancelled », message conservé. Seulement « queued » : un envoi en cours (« processing ») est arrêté par le
     * worker juste avant l'envoi (CommunicationEmailDeliveryWorker). Même règle quand la proforma est annulée ($why). Retourne le nombre de rappels annulés.
     */
    public function cancelQueuedProformaReminders(int $proformaId, string $why = self::CANCEL_PAID): int
    {
        $st = $this->db->prepare("UPDATE communication_message SET status = 'cancelled', error_message = :why, locked_at = NULL, locked_by = NULL
            WHERE id_proforma = :p AND status = 'queued' AND " . self::PROFORMA_REMINDER_SQL);
        $st->execute(['p' => $proformaId, 'why' => $why]);
        return $st->rowCount();
    }

    /** [462] Un message (pris par le worker) qui ne doit pas partir : « cancelled », raison gardée. */
    public function markCancelled(int $id, string $why): void
    {
        $this->executeStatement("UPDATE communication_message SET status = 'cancelled', error_message = :why, locked_at = NULL, locked_by = NULL WHERE id = :id", ['id' => $id, 'why' => $why]);
    }

    public const CANCEL_PAID = 'Anulowane : proforma opłacona przed wysyłką.';
    public const CANCEL_VOID = 'Anulowane : proforma została anulowana.';

    /** locked_by d'un message remis au serveur de courrier : il a pu être accepté, plus de reprise automatique. */
    public const TRANSPORT_STARTED = 'smtp-started';
    /** Le serveur de courrier a accepté le message, l'enregistrement a échoué (repris de ProductionApp, pour tous les types). */
    public const ACCEPTED_UNCONFIRMED = 'Serwer pocztowy przyjął wiadomość, ale nie udało się zapisać potwierdzenia. Sprawdź skrzynkę nadawczą przed ponowieniem.';

    /**
     * Juste avant l'envoi : marque le message pour que resetStaleLocks ne le remette pas en file si le worker s'arrête
     * ensuite. false = la prise ($attempt) n'est plus la nôtre (verrou expiré, autre worker) : ne pas envoyer.
     */
    public function beginTransport(int $id, int $attempt): bool
    {
        $st = $this->db->prepare("UPDATE communication_message SET locked_at = NOW(), locked_by = :started WHERE id = :id AND status = 'processing' AND attempts = :attempt");
        $st->execute(['id' => $id, 'attempt' => $attempt, 'started' => self::TRANSPORT_STARTED]);
        return $st->rowCount() === 1;
    }

    /** Résultat lié à la tentative en cours : un worker en retard ne change pas le message repris par un autre. */
    public function markSent(int $id, string $providerMessageId, int $attempt): void
    {
        $st = $this->db->prepare("UPDATE communication_message SET status = 'sent', provider_message_id = :provider, sent_at = NOW(), error_message = NULL, locked_at = NULL, locked_by = NULL
            WHERE id = :id AND status = 'processing' AND attempts = :attempt");
        $st->execute(['id' => $id, 'provider' => $providerMessageId, 'attempt' => $attempt]);
        if ($st->rowCount() !== 1) throw new \RuntimeException('Nie udało się potwierdzić wysyłki w bazie.');
    }

    /** Accepté par le serveur mais markSent a échoué : « failed » avec la raison (Stan wysyłek), jamais remis en file seul. */
    public function markUnconfirmed(int $id, string $providerMessageId, int $attempt): void
    {
        $this->db->prepare("UPDATE communication_message SET status = 'failed', provider_message_id = :provider, error_message = :why, locked_at = NULL, locked_by = NULL
            WHERE id = :id AND status = 'processing' AND attempts = :attempt")
            ->execute(['id' => $id, 'provider' => $providerMessageId, 'attempt' => $attempt, 'why' => self::ACCEPTED_UNCONFIRMED]);
    }

    /** false = la tentative n'est plus la nôtre : rien n'est changé. */
    public function scheduleRetry(array $message, string $error, int $delaySeconds, bool $final): bool
    {
        $st = $this->db->prepare(
            "UPDATE communication_message SET status = :status, error_message = :error, next_try_at = DATE_ADD(NOW(), INTERVAL :delay SECOND), locked_at = NULL, locked_by = NULL
             WHERE id = :id AND status = 'processing' AND attempts = :attempt"
        );
        $st->execute(['id' => $message['id'], 'attempt' => $message['attempts'], 'status' => $final ? 'failed' : 'queued', 'error' => mb_substr($error, 0, 65000), 'delay' => $delaySeconds]);
        return $st->rowCount() === 1;
    }

    public function recordAttempt(int $messageId, int $attempt, string $status, ?string $providerId, ?string $error, string $startedAt): void
    {
        $this->executeStatement(
            'INSERT INTO communication_message_attempt (id_message, attempt_no, status, provider_message_id, error_message, started_at, finished_at) VALUES (:message, :attempt, :status, :provider, :error, :started, NOW())',
            ['message' => $messageId, 'attempt' => $attempt, 'status' => $status, 'provider' => $providerId, 'error' => $error, 'started' => $startedAt]
        );
    }

    /** E-mail z WZ (shipment_notice) interrompu en cours d'envoi : pas de nouvel essai automatique (ProductionApp). */
    public const STALE_SHIPMENT_NOTICE = 'Przerwana wysyłka e-maila z WZ. Sprawdź skrzynkę nadawczą przed ponowieniem.';
    public const STALE_TRANSPORT = 'Wysyłka przerwana po przekazaniu wiadomości do serwera pocztowego. Sprawdź skrzynkę nadawczą przed ponowieniem.';

    /**
     * Messages restés « processing » plus de 15 minutes (worker arrêté) : remis en file, sauf ceux que le serveur de
     * courrier a peut-être déjà acceptés, qui passent en « failed » (un nouvel essai automatique risquerait un doublon
     * chez le client) : l'e-mail avec le WZ (shipment_notice, reprise de ProductionApp) et tout message déjà remis au
     * serveur (beginTransport).
     */
    public function resetStaleLocks(): void
    {
        $this->executeStatement("UPDATE communication_message SET
            status = CASE WHEN message_type = 'shipment_notice' OR locked_by = :started THEN 'failed' ELSE 'queued' END,
            error_message = CASE WHEN message_type = 'shipment_notice' THEN :stale WHEN locked_by = :started2 THEN :stale2 ELSE error_message END,
            locked_at = NULL, locked_by = NULL WHERE status = 'processing' AND locked_at < DATE_SUB(NOW(), INTERVAL 15 MINUTE)",
            ['stale' => self::STALE_SHIPMENT_NOTICE, 'stale2' => self::STALE_TRANSPORT, 'started' => self::TRANSPORT_STARTED, 'started2' => self::TRANSPORT_STARTED]);
    }
}
