<?php

declare(strict_types=1);

namespace Marketing\Support;

use RuntimeException;

/**
 * Le seul point d'appel de l'API du Cockpit (portail Pilotage) depuis le module.
 *
 * Comme pour l'ERP (ErpClient), rien ne se lit dans les tables d'un autre portail : on passe par son API. L'adresse
 * est celle que le Cockpit publie lui-même pour les autres portails (`pil_api_url` d'erp_cles, « https://<nom>/…/api/
 * cockpit »), le jeton celui de service entre portails (`erp_jeton_service`, en-tête `X-Service-Token`). Le Cockpit
 * n'ouvre au jeton que ses routes d'intégration, en lecture (`erpRouteIntegration`).
 *
 * Aucune nouvelle variable d'environnement : les deux valeurs sont des clés `commun` d'erp_cles, lues par Keys.
 */
final class CockpitClient
{
    /** @var null|callable(string, list<string>, int): array{0:int, 1:string} Transport remplaçable pour les essais. */
    private static $transport = null;

    /** @param null|callable(string, list<string>, int): array{0:int, 1:string} $transport */
    public static function setTransport(?callable $transport): void
    {
        self::$transport = $transport;
    }

    /** L'adresse publiée par le Cockpit, ou null tant qu'il ne l'a pas publiée. */
    public static function base(): ?string
    {
        $base = rtrim((string) (Keys::common('pil_api_url') ?? ''), '/');

        return preg_match('#^https?://#i', $base) === 1 ? $base : null;
    }

    /**
     * GET d'une route d'intégration du Cockpit ; le corps JSON décodé.
     *
     * @param  array<string, scalar> $query
     * @return array<mixed>
     * @throws RuntimeException avec un message lisible (adresse inconnue, jeton absent, refus, Cockpit muet)
     */
    public static function get(string $path, array $query = [], int $timeout = 8): array
    {
        $base = self::base();
        if ($base === null) {
            throw new RuntimeException('Adresse du Cockpit inconnue (pil_api_url) : il la publie à sa première ouverture en https.');
        }
        $token = Keys::common('erp_jeton_service');
        if ($token === null) {
            throw new RuntimeException('Jeton de service entre portails absent (erp_jeton_service).');
        }
        $url     = $base . '/' . ltrim($path, '/') . ($query === [] ? '' : '?' . http_build_query($query));
        $headers = ['Accept: application/json', 'X-Service-Token: ' . $token];

        [$status, $body] = self::$transport !== null ? (self::$transport)($url, $headers, $timeout) : self::transmit($url, $headers, $timeout);
        if ($status === 401 || $status === 403) {
            throw new RuntimeException(sprintf('Le Cockpit refuse la lecture (HTTP %d) : jeton de service ou route non ouverte.', $status));
        }
        if ($status < 200 || $status >= 300) {
            throw new RuntimeException(sprintf('Le Cockpit a répondu HTTP %d.', $status));
        }
        $data = json_decode($body, true);
        if (!is_array($data)) {
            throw new RuntimeException('Réponse du Cockpit illisible.');
        }

        return $data;
    }

    /**
     * @param  list<string> $headers
     * @return array{0:int, 1:string}
     */
    private static function transmit(string $url, array $headers, int $timeout): array
    {
        if (function_exists('curl_init')) {
            $handle = curl_init($url);
            curl_setopt_array($handle, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_CONNECTTIMEOUT => min(4, $timeout),
                CURLOPT_HTTPHEADER     => $headers,
            ]);
            $body   = curl_exec($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            $error  = curl_error($handle);
            curl_close($handle);
            if ($body === false) {
                throw new RuntimeException('Cockpit injoignable : ' . ($error === '' ? 'appel impossible' : $error));
            }

            return [$status, (string) $body];
        }

        $context = stream_context_create(['http' => ['method' => 'GET', 'header' => implode("\r\n", $headers), 'timeout' => $timeout, 'ignore_errors' => true]]);
        $body    = @file_get_contents($url, false, $context);
        if ($body === false) {
            throw new RuntimeException('Cockpit injoignable : appel impossible.');
        }
        $status = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m) === 1) {
                $status = (int) $m[1];
            }
        }

        return [$status, (string) $body];
    }
}
