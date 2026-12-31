<?php
declare(strict_types=1);

namespace App\Services\Utils;

use PDO;

/**
 * Location d'une ligne de la file « outbox » (repris de ProductionApp) : un verrou MySQL de connexion par ligne, rendu tout seul
 * quand le programme s'arrête. Une ligne n'est traitée que par celui qui la tient. Nom du verrou identique à l'ERP d'origine :
 * les deux programmes sur la même base s'excluent.
 */
final class OutboxJobLease
{
    /** Suffixe de locked_by dès que le traitement commence : après une panne, on sait quelle ligne était en cours. */
    private const RUNNING = '#run';

    public function __construct(private PDO $db) {}

    /** $operation(propriétaire) sous le verrou de la ligne. false : ligne tenue ou reprise par un autre, rien n'est fait. */
    public function run(int $id, string $owner, callable $operation): bool
    {
        $name = $this->name($id);
        if (!$this->free($name) || (int) $this->sql('SELECT GET_LOCK(?, 0)', [$name])->fetchColumn() !== 1) { return false; }
        try {
            $running = $owner . self::RUNNING;
            if ($this->sql("UPDATE outbox SET locked_at = NOW(), locked_by = ? WHERE id = ? AND status = 'processing' AND locked_by = ?",
                [$running, $id, $owner])->rowCount() !== 1) { return false; }
            $operation($running);
            return true;
        } finally {
            $this->sql('SELECT RELEASE_LOCK(?)', [$name]);
        }
    }

    /**
     * Lignes « processing » d'un programme arrêté (plus de $minutes, verrou libre) : elles repartent en file. Celle qui était en
     * cours compte une tentative et passe après les autres ; à la dernière tentative, erreur visible au lieu d'une boucle sans fin.
     * @return int lignes reprises
     */
    public function recoverExpired(int $minutes, int $maxAttempts): int
    {
        $rows = $this->sql("SELECT id, attempts, locked_by FROM outbox WHERE status = 'processing' AND locked_at < NOW() - INTERVAL " . max(1, $minutes) . ' MINUTE')->fetchAll(PDO::FETCH_ASSOC);
        $count = 0;
        foreach ($rows as $r) {
            if (!$this->free($this->name((int) $r['id']))) { continue; }
            $started = str_ends_with((string) $r['locked_by'], self::RUNNING);
            $attempts = (int) $r['attempts'] + ($started ? 1 : 0);
            $count += $this->sql("UPDATE outbox SET status = ?, attempts = ?, locked_at = NULL, locked_by = NULL"
                . ($started ? ", last_error = 'OUTBOX_LEASE_EXPIRED', next_try_at = NOW() + INTERVAL 5 MINUTE" : '')
                . " WHERE id = ? AND status = 'processing' AND locked_by <=> ?",
                [$started && $attempts >= $maxAttempts ? 'dead' : 'pending', $attempts, $r['id'], $r['locked_by']])->rowCount();
        }
        return $count;
    }

    /** État de la file (lecture seule) : nombre par statut, lignes en cours et si un programme les tient encore. */
    public function inspect(): array
    {
        $summary = $this->sql('SELECT type, status, COUNT(*) AS count FROM outbox GROUP BY type, status ORDER BY type, status')->fetchAll(PDO::FETCH_ASSOC);
        $rows = $this->sql("SELECT id, type, attempts, TIMESTAMPDIFF(SECOND, locked_at, NOW()) AS age_seconds FROM outbox
            WHERE status = 'processing' ORDER BY locked_at, id LIMIT 50")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$r) { $r['active'] = !$this->free($this->name((int) $r['id'])); }
        unset($r);
        return ['summary' => $summary, 'processing' => $rows];
    }

    private function free(string $name): bool
    {
        return (int) $this->sql('SELECT IS_FREE_LOCK(?)', [$name])->fetchColumn() === 1;
    }

    /** Base + ligne, 64 caractères au plus (même formule que l'ERP d'origine). */
    private function name(int $id): string
    {
        return 'obx:' . substr(hash('sha256', (string) $this->sql('SELECT DATABASE()')->fetchColumn() . '|' . $id), 0, 60);
    }

    private function sql(string $query, array $params = []): \PDOStatement
    {
        $s = $this->db->prepare($query);
        if (!$s || !$s->execute($params)) { throw new \RuntimeException('OUTBOX_LEASE_STORAGE_ERROR'); }
        return $s;
    }
}
