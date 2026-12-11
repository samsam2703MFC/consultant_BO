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
     * Le décompte de la médiathèque face à TF Buddy (les médias recopiés de TF Buddy n'en sont pas : ils n'ont
     * jamais à partir).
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
               LEFT JOIN mar_media_tfb t ON t.media_id = m.id
              WHERE m.source <> 'tfbuddy'"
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

    // --- La recopie de la médiathèque de TF Buddy (migration 064) -------------------------------------------

    /** La dernière demande de la liste : `checked_at`, `synced_at` (heure du serveur), `items`, `error` ; null : jamais. */
    public function syncState(): ?array
    {
        $row = Database::connection()->query(
            'SELECT checked_at, synced_at, items, error,
                    TIMESTAMPDIFF(SECOND, checked_at, NOW()) AS age
               FROM mar_media_tfb_sync WHERE id = 1'
        )->fetch();

        return is_array($row) ? $row : null;
    }

    /** @return array{copies:int, archived:int} les fiches recopiées de TF Buddy, en service et retirées */
    public function copyCounts(): array
    {
        $row = Database::connection()->query(
            "SELECT SUM(archived_at IS NULL) AS copies, SUM(archived_at IS NOT NULL) AS archived FROM mar_media WHERE source = 'tfbuddy'"
        )->fetch();

        return ['copies' => (int) ($row['copies'] ?? 0), 'archived' => (int) ($row['archived'] ?? 0)];
    }

    /** Une seule recopie à la fois sur le serveur : le verrou nommé de MySQL, sans attente. */
    public function lock(): bool
    {
        return (int) Database::connection()->query("SELECT GET_LOCK('mar_media_tfb_sync', 0)")->fetchColumn() === 1;
    }

    public function unlock(): void
    {
        Database::connection()->query("SELECT RELEASE_LOCK('mar_media_tfb_sync')")->fetchColumn();
    }

    /** Note une demande de la liste : réussie (`$items` lus) ou non (`$error`). */
    public function markChecked(?int $items, ?string $error): void
    {
        $statement = Database::connection()->prepare(
            'INSERT INTO mar_media_tfb_sync (id, checked_at, synced_at, items, error)
             VALUES (1, NOW(), IF(:ok1 = 1, NOW(), NULL), :items1, :err1)
             ON DUPLICATE KEY UPDATE checked_at = NOW(),
                                     synced_at = IF(:ok2 = 1, NOW(), synced_at),
                                     items = IF(:ok3 = 1, :items2, items),
                                     error = :err2'
        );
        $ok = $error === null ? 1 : 0;
        $err = $error !== null ? mb_substr($error, 0, 500) : null;
        $statement->execute(['ok1' => $ok, 'ok2' => $ok, 'ok3' => $ok, 'items1' => (int) $items, 'items2' => (int) $items, 'err1' => $err, 'err2' => $err]);
    }

    /**
     * Le fichier du Marketing relié à un média de TF Buddy, versé d'ici ou recopié de là-bas.
     *
     * @return array{id:int, source:string}|null
     */
    public function mediaForTfb(int $tfbId): ?array
    {
        $statement = Database::connection()->prepare(
            "SELECT m.id, m.source FROM mar_media_tfb t JOIN mar_media m ON m.id = t.media_id
              WHERE t.tfb_id = :tfb AND t.status = 'sent' ORDER BY m.source = 'tfbuddy', m.id LIMIT 1"
        );
        $statement->execute(['tfb' => $tfbId]);
        $row = $statement->fetch();

        return is_array($row) ? ['id' => (int) $row['id'], 'source' => (string) $row['source']] : null;
    }

    /**
     * Le code d'une catégorie (ou d'une sous-catégorie de `$parent`) par son libellé chez TF Buddy ; créée si
     * elle manque (code `tfb-…`, rangée après celles du Marketing).
     */
    public function categoryFor(string $label, ?string $parent): string
    {
        $pdo = Database::connection();
        $find = $pdo->prepare(
            'SELECT code FROM mar_media_category WHERE label = :label AND '
            . ($parent === null ? 'parent_code IS NULL' : 'parent_code = :parent') . ' ORDER BY code LIMIT 1'
        );
        $find->execute(['label' => $label] + ($parent === null ? [] : ['parent' => $parent]));
        $code = $find->fetchColumn();
        if (is_string($code)) {
            return $code;
        }

        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower((string) (iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $label) ?: ''))), '-');
        $base = substr('tfb-' . ($slug !== '' ? $slug : 'categorie'), 0, 36);
        $exists = $pdo->prepare('SELECT 1 FROM mar_media_category WHERE code = :code');
        $code = $base;
        for ($n = 2; ; $n++) {
            $exists->execute(['code' => $code]);
            if ($exists->fetchColumn() === false) {
                break;
            }
            $code = $base . '-' . $n;
        }
        $order = (int) $pdo->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM mar_media_category')->fetchColumn();
        $pdo->prepare('INSERT INTO mar_media_category (code, label, parent_code, sort_order) VALUES (:code, :label, :parent, :sort)')
            ->execute(['code' => $code, 'label' => mb_substr($label, 0, 80), 'parent' => $parent, 'sort' => max(900, $order)]);

        return $code;
    }

    /** La boutique du Marketing qui porte ce numéro de magasin de l'ERP ; null : aucune. */
    public function shopForErp(int $erpShopId): ?int
    {
        $statement = Database::connection()->prepare('SELECT id FROM mar_shop WHERE erp_shop_id = :erp ORDER BY id LIMIT 1');
        $statement->execute(['erp' => $erpShopId]);
        $id = $statement->fetchColumn();

        return $id !== false ? (int) $id : null;
    }

    /**
     * Écrit la copie d'un média de TF Buddy (créée ou réécrite, remise en service) et rend son numéro ici.
     *
     * @param array<string,mixed> $row colonnes de `mar_media` (kind, mime, bytes, width, height, name, category_code,
     *                                 subcategory_code, season_code, shop_id, valid_until, cutout, created_at)
     */
    public function saveCopy(int $tfbId, ?int $mediaId, array $row): int
    {
        $pdo = Database::connection();
        $values = [
            'kind' => $row['kind'], 'mime' => $row['mime'], 'bytes' => $row['bytes'], 'width' => $row['width'],
            'height' => $row['height'], 'name' => $row['name'], 'cat' => $row['category_code'], 'sub' => $row['subcategory_code'],
            'season' => $row['season_code'], 'shop' => $row['shop_id'], 'valid' => $row['valid_until'], 'cutout' => $row['cutout'],
        ];
        if ($mediaId === null) {
            $pdo->prepare(
                "INSERT INTO mar_media (kind, file_path, mime, bytes, width, height, sha256, name, category_code, subcategory_code,
                                        season_code, shop_id, valid_until, cutout, source, created_at)
                 VALUES (:kind, '', :mime, :bytes, :width, :height, :sha, :name, :cat, :sub, :season, :shop, :valid, :cutout,
                         'tfbuddy', COALESCE(:created, CURRENT_TIMESTAMP))"
            )->execute($values + ['sha' => hash('sha256', 'tfbuddy:' . $tfbId), 'created' => $row['created_at']]);
            $mediaId = (int) $pdo->lastInsertId();
            $pdo->prepare(
                "INSERT INTO mar_media_tfb (media_id, tfb_id, status, duplicate, http_status, error, attempts, sent_at)
                 VALUES (:id, :tfb, 'sent', 0, NULL, NULL, 0, CURRENT_TIMESTAMP)"
            )->execute(['id' => $mediaId, 'tfb' => $tfbId]);

            return $mediaId;
        }
        $pdo->prepare(
            'UPDATE mar_media SET kind = :kind, mime = :mime, bytes = :bytes, width = :width, height = :height, name = :name,
                    category_code = :cat, subcategory_code = :sub, season_code = :season, shop_id = :shop, valid_until = :valid,
                    cutout = :cutout, archived_at = NULL
              WHERE id = :id'
        )->execute($values + ['id' => $mediaId]);

        return $mediaId;
    }

    /**
     * Retire les copies dont TF Buddy n'a plus le média (archivé ou supprimé chez lui).
     *
     * @param list<int> $seen les numéros de TF Buddy lus à cette recopie
     */
    public function archiveCopiesExcept(array $seen): int
    {
        $sql = "UPDATE mar_media m JOIN mar_media_tfb t ON t.media_id = m.id
                   SET m.archived_at = CURRENT_TIMESTAMP
                 WHERE m.source = 'tfbuddy' AND m.archived_at IS NULL";
        if ($seen !== []) {
            $sql .= ' AND t.tfb_id NOT IN (' . implode(', ', array_map('intval', $seen)) . ')';
        }

        return Database::connection()->exec($sql) ?: 0;
    }
}
