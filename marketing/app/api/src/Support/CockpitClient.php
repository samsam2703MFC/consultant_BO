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
 * n'ouvre au jeton que ses routes d'intégration, en lecture (`erpRouteIntegration`), l'échange du ticket
 * (`POST /acces/ticket`), et depuis le 17/12/2026 les compteurs du rail (`POST /ecrans/vue` et `POST /ecrans/rail`, pour
 * les seules clés `marketing-…` ; UsageController).
 *
 * Aucune nouvelle variable d'environnement : les deux valeurs sont des clés `commun` d'erp_cles, lues par Keys.
 */
final class CockpitClient
{
    /**
     * @var null|callable(string, list<string>, int, string, ?string): array{0:int, 1:string} Transport remplaçable pour
     *      les essais (url, en-têtes, délai, méthode, corps JSON).
     */
    private static $transport = null;

    /** @param null|callable(string, list<string>, int, string, ?string): array{0:int, 1:string} $transport */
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

        [$status, $body] = self::send($url, $headers, $timeout, 'GET', null);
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
     * POST d'une route du Cockpit, au jeton de service, corps JSON : le statut et le corps décodé (vide s'il est
     * illisible), sans lever sur un refus — l'appelant dit ce que veut dire chaque statut. Lève si l'adresse ou le
     * jeton manque, ou si le Cockpit ne répond pas.
     *
     * @param  array<string, mixed> $payload
     * @return array{0:int, 1:array<mixed>}
     * @throws RuntimeException
     */
    public static function post(string $path, array $payload, int $timeout = 8): array
    {
        $base = self::base();
        if ($base === null) {
            throw new RuntimeException('Adresse du Cockpit inconnue (pil_api_url) : il la publie à sa première ouverture en https.');
        }
        $token = Keys::common('erp_jeton_service');
        if ($token === null) {
            throw new RuntimeException('Jeton de service entre portails absent (erp_jeton_service).');
        }
        $url     = $base . '/' . ltrim($path, '/');
        $headers = ['Accept: application/json', 'Content-Type: application/json', 'X-Service-Token: ' . $token];

        [$status, $body] = self::send($url, $headers, $timeout, 'POST', (string) json_encode($payload, JSON_UNESCAPED_UNICODE));
        $data = json_decode($body, true);

        return [$status, is_array($data) ? $data : []];
    }

    /**
     * @param  list<string> $headers
     * @return array{0:int, 1:string}
     */
    private static function send(string $url, array $headers, int $timeout, string $method, ?string $body): array
    {
        return self::$transport !== null
            ? (self::$transport)($url, $headers, $timeout, $method, $body)
            : self::transmit($url, $headers, $timeout, $method, $body);
    }

    /**
     * @param  list<string> $headers
     * @return array{0:int, 1:string}
     */
    private static function transmit(string $url, array $headers, int $timeout, string $method = 'GET', ?string $payload = null): array
    {
        if (function_exists('curl_init')) {
            $handle = curl_init($url);
            curl_setopt_array($handle, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT        => $timeout,
                CURLOPT_CONNECTTIMEOUT => min(4, $timeout),
                CURLOPT_HTTPHEADER     => $headers,
            ]);
            if ($method === 'POST') {
                curl_setopt_array($handle, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => (string) $payload]);
            }
            $body   = curl_exec($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            $error  = curl_error($handle);
            curl_close($handle);
            if ($body === false) {
                throw new RuntimeException('Cockpit injoignable : ' . ($error === '' ? 'appel impossible' : $error));
            }

            return [$status, (string) $body];
        }

        $http = ['method' => $method, 'header' => implode("\r\n", $headers), 'timeout' => $timeout, 'ignore_errors' => true];
        if ($payload !== null) {
            $http['content'] = $payload;
        }
        $context = stream_context_create(['http' => $http]);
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
