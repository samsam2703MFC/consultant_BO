<?php

declare(strict_types=1);

namespace Marketing\Support;

/**
 * La session d'une personne connectée par ses identifiants de l'ERP.
 *
 * Un cookie `HttpOnly` signé (HMAC-SHA256, secret `MAR_SESSION_SECRET`) porte
 * l'identité résolue à la connexion : un compte réseau, et son libellé. Le serveur ne
 * garde rien ; il vérifie la signature et l'échéance à chaque requête. Le
 * périmètre vient donc toujours du serveur — un client qui réécrit le cookie
 * casse la signature, et la requête repart sans identité (fermeture par défaut).
 *
 * Pas de session côté serveur ni de jeton de l'ERP conservé : le module n'en a
 * pas l'usage, et ce qu'on ne garde pas ne fuit pas.
 */
final class Session
{
    public const COOKIE = 'mar_session';

    /** Douze heures : une journée de travail, puis une nouvelle connexion. */
    public const TTL = 43200;

    /**
     * Les portails du siège, dans l'ordre du cockpit (`ERPC_PORTAILS`, `accesPortailsDe` de shared/), avec ce que le
     * sélecteur du rail en montre (12/12/2026, Sam : « manque drop list »).
     */
    public const PORTAILS = ['marketing', 'recrutement', 'formation', 'ouvertures', 'pilotage', 'agents', 'commercial'];
    private const PORTAILS_NOMS = [
        'marketing'   => ['Marketing', 'Campagnes, réseaux sociaux, catalogues'],
        'recrutement' => ['Recrutement', 'Candidats, développement, contrats'],
        'formation'   => ['Formation', 'Formations, manuel du réseau, examens'],
        'ouvertures'  => ['Ouvertures', 'Suivi des ouvertures, formation du franchisé'],
        'pilotage'    => ['Pilotage', 'Le cockpit du réseau'],
        'agents'      => ['Agents IA', 'Le back office de Troop et des agents'],
        'commercial'  => ['Commercial', 'Les commerciaux B2B sur le terrain'],
    ];

    /** Le secret de signature, s'il est assez long pour en être un. */
    public static function secret(): ?string
    {
        $secret = (string) (Keys::get('MAR_SESSION_SECRET') ?? '');

        return strlen($secret) >= 32 ? $secret : null;
    }

    /**
     * Le cookie d'une identité.
     *
     * `read_only` (10/12/2026) : une session ouverte en lecture seule le porte dans le cookie signé (`o`), et le module
     * n'y accepte alors que des lectures. Absent, la session est entière, comme les cookies posés avant cette date.
     *
     * `expires` (12/12/2026) : une session ouverte par le ticket du cockpit ne survit pas à celle d'où elle vient ; la fin
     * du cookie est la plus proche des deux, douze heures ou cette échéance.
     *
     * `portails` et `aller` (12/12/2026) : une session ouverte par le ticket du cockpit garde les portails permis au compte
     * (`p`) et l'adresse d'« aller » du cockpit (`a`) ; une session ouverte par les identifiants de l'ERP n'en a pas.
     *
     * @param array{user_id:int, role:string, shop_ids:list<int>, label:string, read_only?:bool, expires?:int, portails?:list<string>, aller?:?string} $identity
     */
    public static function seal(array $identity, ?int $now = null): string
    {
        $secret = self::secret();
        if ($secret === null) {
            throw new \RuntimeException('MAR_SESSION_SECRET absent ou trop court.');
        }

        $data = [
            'u' => $identity['user_id'],
            'r' => $identity['role'],
            's' => array_values(array_map('intval', $identity['shop_ids'])),
            'l' => $identity['label'],
            'e' => min(($now ?? time()) + self::TTL, (int) ($identity['expires'] ?? PHP_INT_MAX)),
        ];
        if (($identity['read_only'] ?? false) === true) {
            $data['o'] = 1;
        }
        $portails = array_values(array_intersect(self::PORTAILS, $identity['portails'] ?? []));
        if ($portails !== []) {
            $data['p'] = $portails;
            $aller     = self::adresse((string) ($identity['aller'] ?? ''));
            if ($aller !== null) {
                $data['a'] = $aller;
            }
        }
        $payload = self::encode((string) json_encode($data, JSON_UNESCAPED_UNICODE));

        return $payload . '.' . self::encode(hash_hmac('sha256', $payload, $secret, true));
    }

    /**
     * L'identité d'un cookie, s'il est intact et non échu.
     *
     * @return array{user_id:int, role:string, shop_ids:list<int>, label:string, expires:int, read_only:bool, portails:list<string>, aller:?string}|null
     */
    public static function open(string $value, ?int $now = null): ?array
    {
        $secret = self::secret();
        if ($secret === null || substr_count($value, '.') !== 1) {
            return null;
        }

        [$payload, $signature] = explode('.', $value, 2);
        $expected = self::encode(hash_hmac('sha256', $payload, $secret, true));
        if (!hash_equals($expected, $signature)) {
            return null;
        }

        $data = json_decode(self::decode($payload), true);
        if (!is_array($data) || !is_int($data['e'] ?? null) || $data['e'] < ($now ?? time())) {
            return null;
        }

        // Le module sert au pilotage de la marque : seule une session réseau s'ouvre.
        if (($data['r'] ?? null) !== 'BRAND_ADMIN') {
            return null;
        }

        return [
            'user_id'  => (int) ($data['u'] ?? 0),
            'role'     => 'BRAND_ADMIN',
            'shop_ids' => [],
            'label'    => (string) ($data['l'] ?? ''),
            'expires'  => $data['e'],
            'read_only' => ($data['o'] ?? null) === 1,
            'portails'  => array_values(array_intersect(self::PORTAILS, is_array($data['p'] ?? null) ? $data['p'] : [])),
            'aller'     => is_string($data['a'] ?? null) ? self::adresse($data['a']) : null,
        ];
    }

    /** Une adresse donnée au navigateur : « /… » ou http(s), sans espace, guillemet ni chevron ; sinon null. */
    public static function adresse(string $url): ?string
    {
        $url = trim($url);

        return preg_match('#^(/(?!/)|https?://[^/\s"\'<>]+)[^\s"\'<>]*$#i', $url) === 1 ? $url : null;
    }

    /**
     * Le sélecteur des portails d'une session (12/12/2026) : chaque portail permis, avec son adresse. Le Marketing reste
     * ici (`./`) ; les autres passent par l'« aller » du cockpit, qui ouvre le portail sans redemander la connexion (ticket
     * d'une minute pour le Recrutement, cookie commun pour les pages du cockpit). Sans « aller » connu : null, le portail
     * est montré grisé. Une session sans portails (connexion par l'ERP) : liste vide, le sélecteur ne se montre pas.
     *
     * @param  array{portails:list<string>, aller:?string} $identity
     * @return list<array{cle:string, nom:string, role:string, url:?string}>
     */
    public static function portails(array $identity): array
    {
        $liste = [];
        foreach ($identity['portails'] as $cle) {
            [$nom, $role] = self::PORTAILS_NOMS[$cle];
            $url = $cle === 'marketing' ? './' : ($identity['aller'] !== null ? $identity['aller'] . '?vers=' . $cle : null);
            $liste[] = ['cle' => $cle, 'nom' => $nom, 'role' => $role, 'url' => $url];
        }

        return $liste;
    }

    /** L'en-tête qui pose le cookie ; une valeur vide l'efface. */
    public static function header(string $value, bool $secure): string
    {
        $parts = [
            self::COOKIE . '=' . $value,
            'Path=/',
            'Max-Age=' . ($value === '' ? 0 : self::TTL),
            'HttpOnly',
            'SameSite=Lax',
        ];
        if ($secure) {
            $parts[] = 'Secure';
        }

        return 'Set-Cookie: ' . implode('; ', $parts);
    }

    /** Vrai si la requête est arrivée en HTTPS (directement ou derrière un relais). */
    public static function isHttps(array $server): bool
    {
        return ($server['HTTPS'] ?? '') === 'on' || ($server['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    }

    private static function encode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function decode(string $encoded): string
    {
        return (string) base64_decode(strtr($encoded, '-_', '+/'), true);
    }
}
