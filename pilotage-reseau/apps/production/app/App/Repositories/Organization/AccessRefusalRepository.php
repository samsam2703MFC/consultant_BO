<?php
declare(strict_types=1);

namespace App\Repositories\Organization;

use App\Repositories\Workshop\WorkshopRepository;

/** Wywołania /ajax bez prawa do żadnej strony, z której się je wykonuje (n_access_refusal) : jeden wiersz na osobę i adres. */
final class AccessRefusalRepository extends WorkshopRepository
{
    protected string $table = 'n_access_refusal';

    /** Wartość zapisana teraz (bez pamięci podręcznej parametrów : zmiana działa od następnego wywołania). */
    public function mode(): string
    {
        return (string) ($this->all("SELECT value FROM n_prod_param WHERE code = 'access.ajax_check'")[0]['value'] ?? 'log');
    }

    public function add(int $userId, string $method, string $address, string $right, bool $blocked): void
    {
        $this->db->prepare('INSERT INTO n_access_refusal (id_user, method, address, needed_right, blocked, hits, first_at, last_at) VALUES (?, ?, ?, ?, ?, 1, NOW(), NOW())
                            ON DUPLICATE KEY UPDATE needed_right = VALUES(needed_right), blocked = VALUES(blocked), hits = hits + 1, last_at = NOW()')
            ->execute([$userId, $method, mb_substr($address, 0, 160), mb_substr($right, 0, 160), (int) $blocked]);
    }

    /** Ostatnie najpierw. */
    public function recent(int $days): array
    {
        return $this->all("SELECT r.*, COALESCE(NULLIF(TRIM(u.displayed_name), ''), u.login) AS user_name, p.name_pl AS position
            FROM n_access_refusal r JOIN user u ON u.id = r.id_user
            LEFT JOIN n_user_position up ON up.id_user = u.id LEFT JOIN n_position p ON p.id = up.id_position
            WHERE r.last_at >= NOW() - INTERVAL ? DAY ORDER BY r.last_at DESC, r.id DESC LIMIT 300", [$days]);
    }
}
