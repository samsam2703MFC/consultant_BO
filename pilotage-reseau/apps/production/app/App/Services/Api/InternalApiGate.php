<?php
declare(strict_types=1);

namespace App\Services\Api;

use App\Core\Api\InternalApiAuthenticationException;
use App\Core\Api\InternalApiContext;
use PDO;

/**
 * [447] Contrôle de l'API interne (/api/internal/…) : Device ID + clé de « Urządzenia API » (InternalDeviceAuthenticator).
 * Journal d'abord (décision du 29.11.2026) : un appel sans clé valable est noté dans n_api_unauth_call (jour, chemin, IP,
 * raison, nombre) ; il n'est refusé que si api.internal_auth_enforce = 1. La clé n'est jamais écrite.
 */
final class InternalApiGate
{
    public const PARAM = 'api.internal_auth_enforce';

    public function __construct(private InternalDeviceAuthenticator $auth, private PDO $db)
    {
    }

    /** @return array{status: int, description: string}|null null = l'appel continue */
    public function check(string $uri, array $server): ?array
    {
        try {
            InternalApiContext::setDevice($this->auth->authenticate($server));
            return null;
        } catch (InternalApiAuthenticationException $e) {
            [$status, $reason] = [$e->httpStatus(), $e->getMessage()];
        } catch (\Throwable $e) {
            error_log('[internal-api] authentication failure: ' . $e->getMessage());
            [$status, $reason] = [500, 'AUTHENTICATION_FAILED'];
        }
        $enforce = $this->enforced();
        $this->record($uri, (string) ($server['REMOTE_ADDR'] ?? ''), $reason, $enforce);
        return $enforce ? ['status' => $status, 'description' => $reason] : null;
    }

    public function enforced(): bool
    {
        try {
            $st = $this->db->prepare('SELECT value FROM n_prod_param WHERE code = ?');
            $st->execute([self::PARAM]);
            return trim((string) $st->fetchColumn()) === '1';
        } catch (\Throwable) {
            return false;
        }
    }

    /** Appels sans clé valable des $days derniers jours (Urządzenia API). @return list<array<string, mixed>> */
    public function recent(int $days = 7): array
    {
        try {
            $st = $this->db->prepare('SELECT day, path, ip, reason, refused, calls, last_at FROM n_api_unauth_call WHERE day >= CURDATE() - INTERVAL ? DAY ORDER BY last_at DESC LIMIT 100');
            $st->execute([$days]);
            return $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (\Throwable) {
            return [];
        }
    }

    private function record(string $uri, string $ip, string $reason, bool $refused): void
    {
        try {
            $this->db->prepare('INSERT INTO n_api_unauth_call (day, path, ip, reason, refused) VALUES (CURDATE(), ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE calls = calls + 1, last_at = NOW()')
                ->execute([mb_substr((string) preg_replace('/\?.*$/', '', $uri), 0, 120), mb_substr($ip, 0, 45), mb_substr($reason, 0, 40), $refused ? 1 : 0]);
        } catch (\Throwable $e) {
            error_log('[internal-api] unauthenticated call not recorded: ' . $e->getMessage());
        }
    }
}
