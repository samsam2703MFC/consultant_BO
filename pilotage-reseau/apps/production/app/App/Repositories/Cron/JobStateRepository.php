<?php
declare(strict_types=1);

namespace App\Repositories\Cron;

use App\Repositories\Workshop\WorkshopRepository;

/** Dernier passage de chaque tâche en arrière-plan et de chaque boîte e-mail relevée (n_job_state, migration 304). */
final class JobStateRepository extends WorkshopRepository
{
    protected string $table = 'n_job_state';

    public function started(string $code): void
    {
        $this->db->prepare('INSERT INTO n_job_state (code, last_start) VALUES (?, NOW()) ON DUPLICATE KEY UPDATE last_start = NOW()')->execute([$code]);
    }

    public function finished(string $code, int $exit, ?string $error = null): void
    {
        $this->db->prepare('INSERT INTO n_job_state (code, last_start, last_end, last_success, last_exit, failures, last_error)
                VALUES (?, NOW(), NOW(), IF(? = 0, NOW(), NULL), ?, IF(? = 0, 0, 1), ?)
                ON DUPLICATE KEY UPDATE last_end = NOW(), last_success = IF(VALUES(last_exit) = 0, NOW(), last_success), last_exit = VALUES(last_exit),
                    failures = IF(VALUES(last_exit) = 0, 0, failures + 1), last_error = VALUES(last_error)')
            ->execute([$code, $exit, $exit, $exit, $exit === 0 ? null : mb_substr(trim((string) $error), 0, 500)]);
    }

    /** @return array<string, array> code => ligne ; age_end / age_success = minutes depuis le dernier passage (réussi), à défaut depuis l'installation */
    public function states(): array
    {
        return array_column($this->all("SELECT j.*, TIMESTAMPDIFF(MINUTE, COALESCE(j.last_end, s.last_start), NOW()) AS age_end,
                TIMESTAMPDIFF(MINUTE, COALESCE(j.last_success, s.last_start), NOW()) AS age_success
            FROM n_job_state j LEFT JOIN n_job_state s ON s.code = '_since'"), null, 'code');
    }

    /** Boîtes actives dont les $min derniers relevés ont échoué. */
    public function failingMailboxes(int $min): array
    {
        return $this->all("SELECT a.id, a.from_email, j.last_success, j.last_error FROM n_job_state j
            JOIN communication_email_account a ON j.code = CONCAT('mailbox:', a.id)
            WHERE a.is_active = 1 AND j.failures >= ? ORDER BY a.id", [$min]);
    }

    /** @return array<int, string> compte => dernière erreur de relevé */
    public function mailboxErrors(): array
    {
        return array_column($this->all("SELECT CAST(SUBSTRING(code, 9) AS UNSIGNED) AS id, last_error FROM n_job_state WHERE code LIKE 'mailbox:%' AND failures > 0"), 'last_error', 'id');
    }
}
