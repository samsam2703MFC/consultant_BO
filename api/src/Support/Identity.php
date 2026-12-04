<?php

declare(strict_types=1);

namespace Marketing\Support;

/**
 * D'où vient l'identité de la requête, et laquelle.
 *
 * Quatre sources, dans cet ordre :
 *
 * 1. **service** — un autre module du même serveur (Social, cockpit) qui lit ou
 *    écrit par cette API. Il présente `X-Marketing-Service`, comparé en temps
 *    constant à `MAR_SERVICE_TOKEN` ; il agit au niveau du réseau.
 * 2. **trooper** : le socle Trooper, l'assistant du PDG, sur son propre serveur
 *    (04/12/2026) : le jeton de service ne sort pas de ce serveur, Trooper a le
 *    sien. Il présente `X-Trooper-Jeton`, comparé en temps constant à
 *    `MAR_TROOPER_TOKEN` (32 caractères au moins) ; il LIT au niveau du réseau,
 *    en GET seulement. Avec une autre méthode, l'en-tête ne donne rien.
 * 3. **erp** — une personne connectée par ses identifiants de l'ERP : le cookie
 *    signé de `Session`, qui porte son rôle et ses boutiques.
 * 4. **dev** — l'identité de développement, si et seulement si `MAR_DEV_AUTH=1`.
 *    Les en-têtes `X-Dev-*` priment, sinon `MAR_DEV_USER_ID`. À ne jamais laisser
 *    en production : n'importe qui y entre en BRAND_ADMIN.
 *
 * Un jeton présenté (service ou Trooper) et refusé ne retombe sur aucune autre
 * source. Aucune ne s'applique : pas d'identité, et toute route non publique
 * répond 401.
 */
final class Identity
{
    private static ?string $source = null;

    /**
     * @param array<string,mixed> $server  `$_SERVER`
     * @param array<string,mixed> $cookies `$_COOKIE`
     * @return 'service'|'trooper'|'erp'|'dev'|null
     */
    public static function resolve(array $server, array $cookies): ?string
    {
        AuthContext::clear();
        self::$source = null;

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

        $trooper = (string) ($server['HTTP_X_TROOPER_JETON'] ?? '');
        if ($trooper !== '') {
            // Lecture seule : la méthode est lue comme le routeur la lit (Request::fromGlobals), pour qu'une identité
            // Trooper n'existe que pour une requête servie en GET. Faux, trop court ou hors GET : rien, sans repli.
            $expected = (string) (Keys::get('MAR_TROOPER_TOKEN') ?? '');
            $method   = strtoupper((string) ($server['REQUEST_METHOD'] ?? 'GET'));
            if ($method === 'GET' && strlen($expected) >= 32 && hash_equals($expected, $trooper)) {
                AuthContext::set(0, 'BRAND_ADMIN', null);
                return self::$source = 'trooper';
            }
            return null;
        }

        $cookie = (string) ($cookies[Session::COOKIE] ?? '');
        if ($cookie !== '') {
            $identity = Session::open($cookie);
            if ($identity !== null) {
                AuthContext::set($identity['user_id'], $identity['role'], null, $identity['shop_ids']);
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
