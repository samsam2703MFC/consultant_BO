<?php

namespace App\Repositories\Complaint;

use App\Core\Helpers\BaseRepository;
use PDOException;

/**
 * Le dernier envoi de la décision d'une réclamation au panel des franchisés (n_complaint_shop_sync, migration 259) :
 * accepté ou non, avec le code et le message du panel. Une table absente (migration pas encore passée) ne casse
 * rien : l'enregistrement est sauté, la lecture rend une liste vide.
 */
class ComplaintShopSyncRepository extends BaseRepository
{
    protected string $table = 'n_complaint_shop_sync';

    public function record(int $idComplaint, bool $sent, ?int $httpCode, string $message, ?string $status, ?float $qty): void
    {
        try {
            $this->db->prepare('INSERT INTO n_complaint_shop_sync (id_complaint, sent, http_code, message, sent_status, sent_qty, attempted_at)
                VALUES (:id, :sent, :code, :msg, :st, :qty, NOW())
                ON DUPLICATE KEY UPDATE sent = VALUES(sent), http_code = VALUES(http_code), message = VALUES(message),
                    sent_status = VALUES(sent_status), sent_qty = VALUES(sent_qty), attempted_at = VALUES(attempted_at)')
                ->execute([':id' => $idComplaint, ':sent' => $sent ? 1 : 0, ':code' => $httpCode,
                    ':msg' => mb_substr($message, 0, 500), ':st' => $status, ':qty' => $qty]);
        } catch (PDOException $e) {
            error_log(date('Y-m-d H:i:s') . '[complaint_shop_sync] record failed: ' . $e->getMessage());
        }
    }

    /** @return array<int, array> id_complaint => ligne */
    public function byComplaintIds(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($i) => $i > 0)));
        if (!$ids) {
            return [];
        }
        try {
            $st = $this->db->prepare('SELECT * FROM n_complaint_shop_sync WHERE id_complaint IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
            $st->execute($ids);
            $out = [];
            foreach ($st->fetchAll(\PDO::FETCH_ASSOC) as $r) {
                $out[(int) $r['id_complaint']] = $r;
            }
            return $out;
        } catch (PDOException $e) {
            return [];
        }
    }
}
