<?php
namespace App\Repositories\Utils;
use App\Core\Helpers\BaseRepository;
/**
 * File « boutiques des franchisés » (outbox), vidée par Bin/worker_outbox.php.
 */
class OutboxRepository extends BaseRepository
{
    protected string $table = 'outbox';
    protected $allowedColumns = [
        'type',
        'payload_json',
        'status',
        'dedup_key',
        'attempts',
        'last_error',
        'locked_at',
        'locked_by',
    ];

    /** Clé d'unicité : la colonne a 128 caractères, une clé plus longue est remplacée par son empreinte. */
    public static function dedupKey(string $key): string
    {
        return strlen($key) <= 128 ? $key : hash('sha256', $key);
    }

    /** Met un envoi en file ; le même envoi (même clé) n'y entre qu'une fois. */
    public function queue(string $type, array $payload, string $dedupKey): void
    {
        $this->db->prepare('INSERT INTO outbox (type, payload_json, dedup_key) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE id = id')
            ->execute([$type, json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), self::dedupKey($dedupKey)]);
    }

    /** Proforma annulée : ses envois pas encore partis (en attente ou en erreur) sont retirés de la file. */
    public function cancelProforma(string $uuid, string $why): int
    {
        if ($uuid === '') return 0;
        $st = $this->db->prepare("UPDATE outbox SET status = 'cancelled', last_error = ?, locked_at = NULL, locked_by = NULL
            WHERE type IN ('proforma.upload', 'proforma.notify') AND status IN ('pending', 'failed', 'dead')
              AND JSON_UNQUOTE(JSON_EXTRACT(payload_json, '$.proforma_uuid')) = ?");
        $st->execute([$why, $uuid]);
        return $st->rowCount();
    }
}
