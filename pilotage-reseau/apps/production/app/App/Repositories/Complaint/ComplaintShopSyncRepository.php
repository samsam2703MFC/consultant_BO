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

    /** Minutes jusqu'à l'essai automatique suivant, après le n-ième échec ; ensuite plus rien d'automatique (environ 46 h). */
    public const RETRY_MINUTES = [15, 60, 180, 360, 720, 1440];

    /**
     * Suite d'un envoi enregistré par record() : $attempt = numéro de l'essai pour cette décision ; $retry = une panne passagère,
     * à réessayer toute seule (Bin/mail_dispatch.php) ; $decidedQty = quantité acceptée dans l'ERP à cet instant.
     */
    public function plan(int $idComplaint, int $attempt, ?int $decidedQty, bool $retry): void
    {
        $wait = $retry ? (self::RETRY_MINUTES[$attempt - 1] ?? null) : null;
        try {
            $this->db->prepare('UPDATE n_complaint_shop_sync SET attempts = ?, decided_qty = ?, next_try_at = NOW() + INTERVAL ? MINUTE WHERE id_complaint = ?')
                ->execute([$attempt, $decidedQty, $wait, $idComplaint]);
        } catch (\Throwable $e) {
            error_log(date('Y-m-d H:i:s') . '[complaint_shop_sync] plan failed: ' . $e->getMessage());
        }
    }

    /** Décisions non reçues par la boutique dont l'essai automatique est dû. */
    public function dueRetries(int $limit = 10): array
    {
        $st = $this->db->prepare('SELECT * FROM n_complaint_shop_sync WHERE sent = 0 AND next_try_at <= NOW() ORDER BY next_try_at, id_complaint LIMIT ' . max(1, $limit));
        $st->execute();
        return $st->fetchAll(\PDO::FETCH_ASSOC);
    }

    public function stopRetry(int $idComplaint): void
    {
        $this->db->prepare('UPDATE n_complaint_shop_sync SET next_try_at = NULL WHERE id_complaint = ?')->execute([$idComplaint]);
    }

    /**
     * Nouvelle forme du message de décision exigée (n_prod_param complaints.shop_strict, migration 314) ? Non par défaut : la
     * réponse réelle de l'API des boutiques n'a pas été vérifiée.
     */
    public function strictContract(): bool
    {
        try {
            $st = $this->db->prepare("SELECT value FROM n_prod_param WHERE code = 'complaints.shop_strict'");
            $st->execute();
            return trim((string) $st->fetchColumn()) === '1';
        } catch (\Throwable) {
            return false;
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

    /** Décision envoyée pour une réclamation du panel absente de l'ERP (n_complaint_external_decision, migration 260). */
    public function recordExternal(array $row): void
    {
        try {
            $this->db->prepare('INSERT INTO n_complaint_external_decision (complaint_key, id_customer, complaint_type, status, response,
                    compensation_method, accepted_qty, sent, http_code, message, id_user, decided_at)
                VALUES (:k, :c, :t, :s, :r, :cm, :q, :sent, :code, :msg, :u, NOW())
                ON DUPLICATE KEY UPDATE id_customer = VALUES(id_customer), complaint_type = VALUES(complaint_type), status = VALUES(status),
                    response = VALUES(response), compensation_method = VALUES(compensation_method), accepted_qty = VALUES(accepted_qty),
                    sent = VALUES(sent), http_code = VALUES(http_code), message = VALUES(message), id_user = VALUES(id_user),
                    decided_at = VALUES(decided_at)')
                ->execute([':k' => $row['key'], ':c' => $row['id_customer'], ':t' => $row['type'], ':s' => $row['status'], ':r' => $row['response'],
                    ':cm' => $row['compensation'], ':q' => $row['qty'], ':sent' => $row['sent'] ? 1 : 0, ':code' => $row['code'],
                    ':msg' => mb_substr((string) $row['message'], 0, 500), ':u' => $row['id_user']]);
        } catch (PDOException $e) {
            error_log(date('Y-m-d H:i:s') . '[complaint_external_decision] record failed: ' . $e->getMessage());
        }
    }

    /** Les dernières décisions envoyées hors ERP, avec le nom du client. */
    public function externalAll(int $limit = 50): array
    {
        try {
            $st = $this->db->prepare('SELECT d.*, c.company FROM n_complaint_external_decision d LEFT JOIN customer c ON c.id = d.id_customer
                ORDER BY d.decided_at DESC LIMIT ' . max(1, min(500, $limit)));
            $st->execute();
            return $st->fetchAll(\PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            return [];
        }
    }
}
