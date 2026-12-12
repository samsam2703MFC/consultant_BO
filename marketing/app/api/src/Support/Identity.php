<?php

declare(strict_types=1);

namespace Marketing\Support;

/**
 * D'où vient l'identité de la requête, et laquelle.
 *
 * Quatre sources, dans cet ordre :
 *
 * 1. **trooper** : le socle Trooper, l'assistant du PDG, sur son propre serveur
 *    (04/12/2026) : le jeton de service ne sort pas de ce serveur, Trooper a le
 *    sien. Il présente `X-Trooper-Jeton`, comparé en temps constant à la clé
 *    commune `trooper_jeton_service` d'`erp_cles` (32 caractères au moins), la même
 *    que pour le cockpit et le Social, tirée et renouvelée par le cockpit
 *    (`shared/bin/trooper_jeton.php` de consultant_BO). Il LIT au niveau du réseau,
 *    en GET seulement, hors des réglages et des clés du module (`forbids`, 403).
 *    Présenté, il décide seul : avec une autre méthode, ou faux, rien, même si un
 *    jeton de service juste l'accompagne.
 * 2. **service** — un autre module du même serveur (Social, cockpit) qui lit ou
 *    écrit par cette API. Il présente `X-Marketing-Service`, comparé en temps
 *    constant à `MAR_SERVICE_TOKEN` ; il agit au niveau du réseau.
 * 3. **erp** — une personne connectée par ses identifiants de l'ERP : le cookie
 *    signé de `Session`, qui porte son rôle et ses boutiques. Ouverte en lecture
 *    seule (10/12/2026, le robot des captures), elle ne passe que des lectures :
 *    le routeur refuse le reste (`refusesWrite`, 403).
 * 4. **dev** — l'identité de développement, si et seulement si `MAR_DEV_AUTH=1`.
 *    Les en-têtes `X-Dev-*` priment, sinon `MAR_DEV_USER_ID`. À ne jamais laisser
 *    en production : n'importe qui y entre en BRAND_ADMIN.
 *
 * Un jeton présenté (Trooper ou service) et refusé ne retombe sur aucune autre
 * source. Aucune ne s'applique : pas d'identité, et toute route non publique
 * répond 401.
 */
final class Identity
{
    /**
     * Ce que Trooper ne lit pas, même en GET : les réglages et les clés du module (l'écran des clés montre les quatre
     * derniers caractères de chaque secret). Défense en profondeur, comme la liste interdite du cockpit.
     */
    public const TROOPER_FORBIDDEN = '#^/api/v1/marketing/(keys|variables)(/|$)#';

    private static ?string $source = null;

    /** Vrai si la session de la requête a été ouverte en lecture seule. */
    private static bool $readOnly = false;

    /** Les portails de la session ouverte par le ticket du cockpit, avec leur adresse (vide sinon). */
    private static array $portails = [];

    /**
     * @param array<string,mixed> $server  `$_SERVER`
     * @param array<string,mixed> $cookies `$_COOKIE`
     * @return 'trooper'|'service'|'erp'|'dev'|null
     */
    public static function resolve(array $server, array $cookies): ?string
    {
        AuthContext::clear();
        self::$source   = null;
        self::$readOnly = false;
        self::$portails = [];

        $trooper = (string) ($server['HTTP_X_TROOPER_JETON'] ?? '');
        if ($trooper !== '') {
            // Présenté, il décide seul. Lecture seule : la méthode est lue comme le routeur la lit (Request::fromGlobals),
            // pour qu'une identité Trooper n'existe que pour une requête servie en GET. Faux, trop court ou hors GET :
            // rien, sans repli sur le jeton de service, la session ou l'identité de développement.
            $expected = (string) (Keys::common('trooper_jeton_service') ?? '');
            $method   = strtoupper((string) ($server['REQUEST_METHOD'] ?? 'GET'));
            if ($method === 'GET' && strlen($expected) >= 32 && hash_equals($expected, $trooper)) {
                AuthContext::set(0, 'BRAND_ADMIN', null);
                return self::$source = 'trooper';
            }
            return null;
        }

        $token   = (string) (Keys::get('MAR_SERVICE_TOKEN') ?? '');
        $offered = (string) ($server['HTTP_X_MARKETING_SERVICE'] ?? '');
        if ($offered !== '') {
            // Un jeton présenté et faux ne retombe pas sur une autre source : c'est une erreur, pas un visiteur.
            if (strlen($token) >= 32 && hash_equals($token, $offered)) {
                AuthContext::set(0, 'BRAND_ADMIN', null);
                return self::$source = 'service';
            }
            return null;
        }

        $cookie = (string) ($cookies[Session::COOKIE] ?? '');
        if ($cookie !== '') {
            $identity = Session::open($cookie);
            if ($identity !== null) {
                AuthContext::set($identity['user_id'], $identity['role'], null, $identity['shop_ids']);
                self::$readOnly = $identity['read_only'];
                self::$portails = Session::portails($identity);
                return self::$source = 'erp';
            }
        }

        if (Env::get('MAR_DEV_AUTH') === '1') {
            $userId = (int) ($server['HTTP_X_DEV_USER_ID'] ?? Env::get('MAR_DEV_USER_ID', '0'));
            $role   = (string) ($server['HTTP_X_DEV_ROLE'] ?? Env::get('MAR_DEV_ROLE', 'BRAND_ADMIN'));
            $shops  = array_filter(explode(',', (string) ($server['HTTP_X_DEV_SHOPS'] ?? Env::get('MAR_DEV_SHOPS', ''))));

            if ($userId > 0) {
                AuthContext::set($userId, $role, null, array_map('intval', $shops));
                return self::$source = 'dev';
            }
        }

        return null;
    }

    /** La source retenue pour la requête en cours. */
    public static function source(): ?string
    {
        return self::$source;
    }

    /** Vrai si l'identité de la requête n'a pas droit à ce chemin (403) : Trooper sur un chemin de `TROOPER_FORBIDDEN`. */
    public static function forbids(string $path): bool
    {
        return self::$source === 'trooper' && preg_match(self::TROOPER_FORBIDDEN, $path) === 1;
    }

    /**
     * Le sélecteur des portails de la session (12/12/2026) : vide hors d'une session ouverte par le ticket du cockpit.
     *
     * @return list<array{cle:string, nom:string, role:string, url:?string}>
     */
    public static function portails(): array
    {
        return self::$source === 'erp' ? self::$portails : [];
    }

    /** Vrai si la requête vient d'une session ouverte en lecture seule. */
    public static function readOnly(): bool
    {
        return self::$source === 'erp' && self::$readOnly;
    }

    /** Vrai si l'identité de la requête n'a pas le droit d'écrire (403) : une session en lecture seule, hors GET et HEAD. */
    public static function refusesWrite(string $method): bool
    {
        return self::readOnly() && !in_array(strtoupper($method), ['GET', 'HEAD'], true);
    }

    /** Le libellé de la personne connectée par l'ERP (lu dans son cookie). */
    public static function label(array $cookies): ?string
    {
        if (self::$source !== 'erp') {
            return null;
        }
        $identity = Session::open((string) ($cookies[Session::COOKIE] ?? ''));

        return $identity['label'] ?? null;
    }
}
