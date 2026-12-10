<?php

declare(strict_types=1);

namespace Marketing\Repository;

use Marketing\Support\Database;
use PDO;

/**
 * La médiathèque versée dans celle de TF Buddy (migration 062) : seul endroit où son SQL s'écrit.
 *
 * `mar_media_tfb` dit, fichier par fichier, ce que TF Buddy a répondu à l'envoi ;
 * `mar_media_tfb_link` garde les liens signés (15 minutes) que le lien stable redonne.
 */
final class MediaTfbRepository
{
    /**
     * Ce qu'un envoi a besoin de savoir d'un fichier : ses colonnes, ses libellés, l'identifiant
     * de sa boutique et de son produit dans l'ERP, et son état d'envoi.
     */
    private const SELECT = <<<'SQL'
        SELECT m.id, m.kind, m.file_path, m.thumb_path, m.web_path, m.mime, m.bytes, m.width, m.height, m.sha256,
               m.name, m.cutout, m.source, m.valid_until, m.archived_at,
               m.category_code, c.label AS category_label,
               m.subcategory_code, sc.label AS subcategory_label,
               m.season_code, se.label AS season_label,
               m.offer_item_id, oi.name AS offer_item_name, oi.sku_ref AS offer_item_sku,
               m.shop_id, sh.name AS shop_name, sh.erp_shop_id AS shop_erp_id,
               t.tfb_id, t.status AS tfb_status, t.attempts AS tfb_attempts
          FROM mar_media m
          LEFT JOIN mar_media_category c  ON c.code  = m.category_code
          LEFT JOIN mar_media_category sc ON sc.code = m.subcategory_code
          LEFT JOIN mar_media_season   se ON se.code = m.season_code
          LEFT JOIN mar_offer_item     oi ON oi.id   = m.offer_item_id
          LEFT JOIN mar_shop           sh ON sh.id   = m.shop_id
          LEFT JOIN mar_media_tfb      t  ON t.media_id = m.id
        SQL;

    /**
     * Les fichiers à verser, du plus ancien au plus récent : ceux de la médiathèque (pas les retirés),
     * pas encore envoyés avec succès. `$only` limite à un fichier.
     *
     * @return list<array<string,mixed>>
     */
    public function pending(?int $only = null, int $limit = 1000): array
    {
        $sql = self::SELECT . " WHERE m.archived_at IS NULL AND (t.status IS NULL OR t.status <> 'sent')"
            . ($only !== null ? ' AND m.id = :only' : '')
            . ' ORDER BY m.id LIMIT :limit';
        $statement = Database::connection()->prepare($sql);
        if ($only !== null) {
            $statement->bindValue('only', $only, PDO::PARAM_INT);
        }
        $statement->bindValue('limit', max(1, $limit), PDO::PARAM_INT);
        $statement->execute();

        return $statement->fetchAll();
    }

    /**
     * Le décompte de la médiathèque face à TF Buddy.
     *
     * @return array{total:int, archived:int, sent:int, failed:int, waiting:int}
     */
    public function counts(): array
    {
        $row = Database::connection()->query(
            "SELECT COUNT(*) AS total,
                    SUM(m.archived_at IS NOT NULL) AS archived,
                    SUM(m.archived_at IS NULL AND t.status = 'sent') AS sent,
                    SUM(m.archived_at IS NULL AND t.status = 'failed') AS failed,
                    SUM(m.archived_at IS NULL AND t.status IS NULL) AS waiting
               FROM mar_media m
               LEFT JOIN mar_media_tfb t ON t.media_id = m.id"
        )->fetch();

        return [
            'total'    => (int) ($row['total'] ?? 0),
            'archived' => (int) ($row['archived'] ?? 0),
            'sent'     => (int) ($row['sent'] ?? 0),
            'failed'   => (int) ($row['failed'] ?? 0),
            'waiting'  => (int) ($row['waiting'] ?? 0),
        ];
    }

    /** Un envoi réussi : le numéro rendu par TF Buddy. */
    public function markSent(int $mediaId, int $tfbId, bool $duplicate, int $httpStatus): void
    {
        $statement = Database::connection()->prepare(
            "INSERT INTO mar_media_tfb (media_id, tfb_id, status, duplicate, http_status, error, attempts, sent_at)
             VALUES (:id, :tfb, 'sent', :dup, :http, NULL, 1, CURRENT_TIMESTAMP)
             ON DUPLICATE KEY UPDATE tfb_id = VALUES(tfb_id), status = 'sent', duplicate = VALUES(duplicate),
                                     http_status = VALUES(http_status), error = NULL, attempts = attempts + 1,
                                     sent_at = COALESCE(sent_at, CURRENT_TIMESTAMP)"
        );
        $statement->execute(['id' => $mediaId, 'tfb' => $tfbId, 'dup' => $duplicate ? 1 : 0, 'http' => $httpStatus]);
    }

    /** Un envoi refusé ou impossible : la raison, gardée pour le compte rendu et la reprise. */
    public function markFailed(int $mediaId, ?int $httpStatus, string $error): void
    {
        $statement = Database::connection()->prepare(
            "INSERT INTO mar_media_tfb (media_id, tfb_id, status, duplicate, http_status, error, attempts)
             VALUES (:id, NULL, 'failed', 0, :http, :err, 1)
             ON DUPLICATE KEY UPDATE status = 'failed', http_status = VALUES(http_status), error = VALUES(error),
                                     attempts = attempts + 1"
        );
        $statement->execute(['id' => $mediaId, 'http' => $httpStatus, 'err' => mb_substr($error, 0, 500)]);
    }

    /**
     * Ce que le lien stable a besoin de savoir d'un fichier, par son empreinte : ses chemins locaux
     * (le repli) et son numéro chez TF Buddy s'il y a été versé.
     *
     * @return array{id:int, kind:string, file_path:string, thumb_path:?string, web_path:?string, tfb_id:?int}|null
     */
    public function findForLink(string $sha256): ?array
    {
        $statement = Database::connection()->prepare(
            "SELECT m.id, m.kind, m.file_path, m.thumb_path, m.web_path, t.tfb_id
               FROM mar_media m
               LEFT JOIN mar_media_tfb t ON t.media_id = m.id AND t.status = 'sent'
              WHERE m.sha256 = :sha"
        );
        $statement->execute(['sha' => $sha256]);
        $row = $statement->fetch();
        if (!is_array($row)) {
            return null;
        }

        return [
            'id'         => (int) $row['id'],
            'kind'       => (string) $row['kind'],
            'file_path'  => (string) $row['file_path'],
            'thumb_path' => $row['thumb_path'] !== null ? (string) $row['thumb_path'] : null,
            'web_path'   => $row['web_path'] !== null ? (string) $row['web_path'] : null,
            'tfb_id'     => $row['tfb_id'] !== null ? (int) $row['tfb_id'] : null,
        ];
    }

    /** Un lien signé encore bon pour `$marginSeconds` au moins, ou null. */
    public function cachedLink(int $mediaId, string $variant, int $marginSeconds): ?string
    {
        $statement = Database::connection()->prepare(
            'SELECT url FROM mar_media_tfb_link
              WHERE media_id = :id AND variant = :variant AND expires_at > DATE_ADD(NOW(), INTERVAL :margin SECOND)'
        );
        $statement->bindValue('id', $mediaId, PDO::PARAM_INT);
        $statement->bindValue('variant', $variant);
        $statement->bindValue('margin', $marginSeconds, PDO::PARAM_INT);
        $statement->execute();
        $url = $statement->fetchColumn();

        return is_string($url) && $url !== '' ? $url : null;
    }

    /** Garde un lien signé jusqu'à `$ttlSeconds` (heure du serveur). */
    public function storeLink(int $mediaId, string $variant, string $url, int $ttlSeconds): void
    {
        $statement = Database::connection()->prepare(
            'INSERT INTO mar_media_tfb_link (media_id, variant, url, expires_at)
             VALUES (:id, :variant, :url, DATE_ADD(NOW(), INTERVAL :ttl SECOND))
             ON DUPLICATE KEY UPDATE url = VALUES(url), expires_at = VALUES(expires_at)'
        );
        $statement->bindValue('id', $mediaId, PDO::PARAM_INT);
        $statement->bindValue('variant', $variant);
        $statement->bindValue('url', $url);
        $statement->bindValue('ttl', $ttlSeconds, PDO::PARAM_INT);
        $statement->execute();
    }
}
