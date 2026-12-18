<?php
declare(strict_types=1);

/**
 * La connexion d'un magasin au dashboard (18/12/2026). Sam : « pour le dashboard shop, il faut qu'il puisse se connecter
 * via le form de base (page design Atelier : téléphone, code PIN et ensuite leur code SMS) ; ils ne peuvent pas avoir
 * leur accès via d'autres sites (token tient 24 h), mais moi du consultant je peux entrer dans tous » ; puis « le modèle
 * est téléphone, PIN et réception d'un code SMS » ; maquette docs/maquettes/acces-dashboard-magasin validée.
 *
 * La page de connexion (/connexion/, volet Magasin) envoie le téléphone et le PIN du compte TF Buddy d'un employé du
 * magasin ; TF Buddy envoie le code par SMS (les routes /panel/auth/* du panel, comme la fenêtre du dashboard :
 * panel/src/tfb_magasin.php). Le magasin est celui que dit le jeton de TF Buddy — jamais un choix de la page. Un magasin
 * fermé, ou un compte sans magasin : refusé, la session de TF Buddy fermée.
 *
 * La session du cockpit : une ligne de `panel_acces_connexion` (qui, quand, quel appareil, jusqu'à quand) et le cookie
 * cockpit_m signé qui la désigne (shared/src/acces.php, accesCookieMagasin), 24 heures, HttpOnly, SameSite Strict : il
 * ne part jamais d'un autre site. Fermer la ligne (déconnexion, Pilotage › Accès & usage) ferme la session.
 * Les jetons de TF Buddy sont rendus au navigateur une fois, pour que le dashboard ne redemande pas la connexion
 * (`tfb-magasin:{shop}`, panel/public/dashboard/tfb-magasin.js) ; ils ne sont ni gardés ni journalisés ici, pas plus que
 * le PIN ou le code SMS.
 *
 * Les minutes (`panel_usage_minute`) : le dashboard d'une session de magasin envoie un signe par minute quand l'onglet
 * est visible et qu'on s'en sert (panel/public/dashboard/presence.js) ; une minute se compte une fois par magasin. Le
 * siège qui regarde un dashboard ne compte pas.
 *
 *   POST /acces/magasin/telephone {phone, pin}           → {etape: "sms", challenge, texte} | {ok, shop, nom, jetons}
 *   POST /acces/magasin/code      {challenge, code, phone} → {ok, shop, nom, jetons}
 *   POST /acces/magasin/sms       {challenge}             → {ok}
 *   POST /dashboard/presence      {shop, page}            → {ok, compte}
 *
 * Tests : php shared/bin/tests_acces_magasin_tel.php
 */

/** Les pages du dashboard qu'on compte : la `vue` de l'adresse, 40 caractères au plus (le reste : « autre »). */
const AMG_PAGE_MAX = 40;

function amgTables(): void
{
    static $fait = false;
    if ($fait) { return; }
    Db::exec('CREATE TABLE IF NOT EXISTS panel_acces_connexion ('
        . 'id INT AUTO_INCREMENT PRIMARY KEY, shop INT NOT NULL DEFAULT 0, employe VARCHAR(40) NULL, nom VARCHAR(80) NULL,'
        . 'tel VARCHAR(24) NULL, appareil VARCHAR(60) NULL, le DATETIME NOT NULL, expire DATETIME NULL,'
        . 'resultat VARCHAR(10) NOT NULL, motif VARCHAR(160) NULL, derniere DATETIME NULL, ferme_le DATETIME NULL,'
        . 'ferme_par VARCHAR(40) NULL, INDEX (shop, le), INDEX (le)'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    Db::exec('CREATE TABLE IF NOT EXISTS panel_usage_minute ('
        . 'shop INT NOT NULL, jour DATE NOT NULL, minute SMALLINT NOT NULL, page VARCHAR(40) NOT NULL DEFAULT "",'
        . 'sid INT NULL, PRIMARY KEY (shop, jour, minute), INDEX (jour)'
        . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $fait = true;
}

/* ── Ce qui ne dépend de rien (testé) ─────────────────────────────────────────────────────────────────────────── */

/** Le téléphone au format international, comme la fenêtre du dashboard (00… → +…, 0… → +32…) ; null s'il est illisible. */
function amgTelephone(string $brut): ?string
{
    $t = (string) preg_replace('/[^\d+]/', '', $brut);
    $t = str_starts_with($t, '00') ? '+' . substr($t, 2) : (str_starts_with($t, '0') ? '+32' . substr($t, 1) : $t);
    return preg_match('/^\+[1-9]\d{7,14}$/', $t) === 1 ? $t : null;
}

/** Le téléphone tel qu'on le garde et le montre : l'indicatif et les deux derniers chiffres (« +32 •• •• 12 »). */
function amgTelMasque(?string $t): string
{
    $t = (string) $t;
    if (strlen($t) < 6) { return ''; }
    return substr($t, 0, 3) . ' •• •• ' . substr($t, -2);
}

/** L'appareil, en quelques mots, depuis le User-Agent (« iPad · Safari », « Windows · Chrome ») : rien de plus n'est gardé. */
function amgAppareil(string $ua): string
{
    $os = match (true) {
        (bool) preg_match('/iPad/i', $ua) => 'iPad',
        (bool) preg_match('/iPhone/i', $ua) => 'iPhone',
        (bool) preg_match('/Android/i', $ua) => preg_match('/Mobile/i', $ua) ? 'Android' : 'Tablette Android',
        (bool) preg_match('/Windows/i', $ua) => 'Windows',
        (bool) preg_match('/Macintosh|Mac OS X/i', $ua) => 'Mac',
        (bool) preg_match('/CrOS/i', $ua) => 'Chromebook',
        (bool) preg_match('/Linux/i', $ua) => 'Linux',
        default => 'Appareil inconnu',
    };
    $nav = match (true) {
        (bool) preg_match('/Edg\//', $ua) => 'Edge',
        (bool) preg_match('/Firefox\//', $ua) => 'Firefox',
        (bool) preg_match('/Chrome\/|CriOS\//', $ua) => 'Chrome',
        (bool) preg_match('/Safari\//', $ua) => 'Safari',
        default => '',
    };
    return $nav !== '' ? $os . ' · ' . $nav : $os;
}

/** Le magasin que dit un jeton de TF Buddy (`shop`, `id_shop` ou `shop_id`), ou null. */
function amgMagasinDuJeton(array $charge): ?string
{
    foreach (['shop', 'id_shop', 'shop_id'] as $k) {
        if (isset($charge[$k]) && is_numeric($charge[$k]) && (int) $charge[$k] > 0) { return (string) (int) $charge[$k]; }
    }
    return null;
}

/** Le nom de l'employé d'un jeton de TF Buddy, s'il le porte (80 caractères), sinon null. */
function amgNomDuJeton(array $charge): ?string
{
    foreach (['name', 'full_name', 'display_name'] as $k) {
        if (is_string($charge[$k] ?? null) && trim($charge[$k]) !== '') { return mb_substr(trim($charge[$k]), 0, 80); }
    }
    $n = trim((string) ($charge['first_name'] ?? '') . ' ' . (string) ($charge['last_name'] ?? ''));
    return $n !== '' ? mb_substr($n, 0, 80) : null;
}

/** La page comptée : la vue du dashboard, en lettres, chiffres, « - » et « _ » ; vide : « accueil ». */
function amgPage(mixed $v): string
{
    $p = substr((string) preg_replace('/[^A-Za-z0-9_-]/', '', is_scalar($v) ? (string) $v : ''), 0, AMG_PAGE_MAX);
    return $p !== '' ? $p : 'accueil';
}

/** La minute du jour (0 à 1439) et le jour, à l'heure de Bruxelles : ['Y-m-d', n]. */
function amgMinute(?int $t = null): array
{
    $d = (new DateTimeImmutable('@' . ($t ?? time())))->setTimezone(new DateTimeZone('Europe/Brussels'));
    return [$d->format('Y-m-d'), (int) $d->format('G') * 60 + (int) $d->format('i')];
}

/* ── La base ──────────────────────────────────────────────────────────────────────────────────────────────────── */

/** Une ligne de connexion : un refus (shop peut être 0) ou une session ouverte ; rend l'id. */
function amgJournaliser(array $l): int
{
    amgTables();
    Db::exec('INSERT INTO panel_acces_connexion (shop, employe, nom, tel, appareil, le, expire, resultat, motif) VALUES (?, ?, ?, ?, ?, NOW(), ?, ?, ?)', [
        (int) ($l['shop'] ?? 0), isset($l['employe']) ? mb_substr((string) $l['employe'], 0, 40) : null, $l['nom'] ?? null,
        amgTelMasque($l['tel'] ?? null) ?: null, amgAppareil((string) ($_SERVER['HTTP_USER_AGENT'] ?? '')),
        $l['expire'] ?? null, (string) $l['resultat'], isset($l['motif']) ? mb_substr((string) $l['motif'], 0, 160) : null]);
    return (int) Db::pdo()->lastInsertId();
}

/** Fermer la session de la requête (déconnexion). */
function amgFermerCourante(string $par): void
{
    $m = accesMagasinSession();
    if ($m === null) { return; }
    try { Db::exec('UPDATE panel_acces_connexion SET ferme_le = NOW(), ferme_par = ? WHERE id = ? AND ferme_le IS NULL', [mb_substr($par, 0, 40), $m['sid']]); }
    catch (Throwable $e) { /* rien à fermer */ }
}

/** Fermer toutes les sessions ouvertes d'un magasin (Pilotage) ; rend leur nombre. */
function amgFermerMagasin(int $shop, string $par): int
{
    amgTables();
    $n = (int) (Db::row("SELECT COUNT(*) n FROM panel_acces_connexion WHERE shop = ? AND resultat = 'ok' AND ferme_le IS NULL AND expire > NOW()", [$shop])['n'] ?? 0);
    Db::exec("UPDATE panel_acces_connexion SET ferme_le = NOW(), ferme_par = ? WHERE shop = ? AND resultat = 'ok' AND ferme_le IS NULL", [mb_substr($par, 0, 40), $shop]);
    return $n;
}

/* ── La connexion ─────────────────────────────────────────────────────────────────────────────────────────────── */

/** La clé du frein d'une adresse IP (8 essais ratés en 15 minutes, accesFreine), jamais l'adresse en clair. */
function amgCleIp(): string
{
    return 'mip:' . substr(hash('sha256', (string) ($_SERVER['REMOTE_ADDR'] ?? '') . '|' . authSecret()), 0, 16);
}

/**
 * Ouvrir la session du magasin que disent les jetons de TF Buddy : le cookie, la ligne, les jetons rendus. Un magasin
 * absent du jeton ou qui n'est pas un magasin ouvert du réseau : refusé, la session de TF Buddy fermée.
 */
function amgOuvrir(array $j, ?string $tel): array
{
    $c = function_exists('tfbmCharge') ? (tfbmCharge((string) $j['acces']) ?? []) : [];
    $shop = amgMagasinDuJeton($c);
    $nom = amgNomDuJeton($c);
    if ($shop === null || !isset(accesMagasins()[$shop])) {
        if (is_string($j['renouvellement'] ?? null) && $j['renouvellement'] !== '') { tfbmPost('/panel/auth/logout', ['refresh_token' => $j['renouvellement']]); }
        $motif = $shop === null ? 'compte TF Buddy sans magasin' : 'magasin ' . $shop . ' pas ouvert au réseau';
        amgJournaliser(['shop' => (int) ($shop ?? 0), 'employe' => $c['sub'] ?? null, 'nom' => $nom, 'tel' => $tel, 'resultat' => 'refuse', 'motif' => $motif]);
        http_response_code(403);
        return ['error' => $shop === null ? 'Ce compte TF Buddy ne dit pas son magasin : connectez le compte d’un employé du magasin.'
            : 'Ce compte TF Buddy n’est pas celui d’un magasin ouvert du réseau.'];
    }
    $exp = time() + ACCES_TTL_MAGASIN;
    $sid = amgJournaliser(['shop' => (int) $shop, 'employe' => $c['sub'] ?? null, 'nom' => $nom, 'tel' => $tel,
        'expire' => date('Y-m-d H:i:s', $exp), 'resultat' => 'ok']);
    accesCookie(ACCES_COOKIE_MAGASIN, accesCookieMagasin($shop, $sid, $exp), $exp, 'Strict');
    if (function_exists('journalAdd')) { journalAdd('dashboard', 'Sécurité', null, 'Connexion au dashboard : ' . accesNomMagasin($shop) . ' (téléphone, PIN, SMS)'); }
    return ['ok' => true, 'shop' => $shop, 'nom' => accesNomMagasin($shop), 'fin' => $exp, 'jetons' => $j];
}

function amgRoute(string $method, string $path): ?array
{
    if (!str_starts_with($path, '/acces/magasin/')) { return null; }
    if ($method !== 'POST' || !function_exists('tfbmPost')) { http_response_code(404); return ['error' => 'route inconnue']; }
    $b = body();
    if (accesFreine(amgCleIp())) { http_response_code(429); return ['error' => 'Trop d’essais depuis cet appareil. Réessayez dans un quart d’heure.']; }
    if ($path === '/acces/magasin/telephone') {
        $tel = amgTelephone((string) ($b['phone'] ?? ''));
        $pin = (string) preg_replace('/\D/', '', (string) ($b['pin'] ?? ''));
        if ($tel === null) { http_response_code(422); return ['error' => 'Numéro de téléphone invalide : au format international (+32…, +48…).']; }
        if (strlen($pin) < 4) { http_response_code(422); return ['error' => 'Le PIN est attendu.']; }
        $cleTel = 'mt:' . substr(hash('sha256', $tel . '|' . authSecret()), 0, 16);
        if (accesFreine($cleTel)) { http_response_code(429); return ['error' => 'Trop d’essais pour ce téléphone. Réessayez dans un quart d’heure.']; }
        [$code, $c] = tfbmPost('/panel/auth/login', ['phone' => $tel, 'pin' => $pin]);
        if ($code === 200 && ($j = tfbmJetons($c)) !== null) { return amgOuvrir($j, $tel); }
        $ch = is_array($c) ? ($c['challenge'] ?? $c['data']['challenge'] ?? null) : null;
        if ($code >= 200 && $code < 300 && is_string($ch) && $ch !== '') {
            return ['etape' => 'sms', 'challenge' => $ch, 'texte' => 'Un code a été envoyé par SMS au ' . amgTelMasque($tel) . '.'];
        }
        $err = tfbmCodeErreur($c);
        if ($code !== 0 && $code !== 429 && $err !== 'PANEL_AUTH_RESEND_WAIT') {
            accesEchec($cleTel); accesEchec(amgCleIp());
            amgJournaliser(['tel' => $tel, 'resultat' => 'refuse', 'motif' => 'téléphone ou PIN refusé' . ($err !== '' ? ' (' . $err . ')' : '')]);
        }
        http_response_code($code === 0 ? 502 : ($code === 429 ? 429 : ($err === 'PANEL_AUTH_INPUT' ? 422 : 401)));
        return ['error' => tfbmMotif($code, $c), 'attente' => $err === 'PANEL_AUTH_RESEND_WAIT'];
    }
    if ($path === '/acces/magasin/code') {
        $ch = trim((string) ($b['challenge'] ?? ''));
        $sms = (string) preg_replace('/\D/', '', (string) ($b['code'] ?? ''));
        if ($ch === '' || strlen($sms) < 4) { http_response_code(422); return ['error' => 'Le code reçu par SMS est attendu.']; }
        [$code, $c] = tfbmPost('/panel/auth/confirm', ['challenge' => $ch, 'code' => $sms]);
        if ($code >= 200 && $code < 300 && ($j = tfbmJetons($c)) !== null) { return amgOuvrir($j, amgTelephone((string) ($b['phone'] ?? ''))); }
        if ($code !== 0 && $code !== 429) {
            accesEchec(amgCleIp());
            amgJournaliser(['tel' => amgTelephone((string) ($b['phone'] ?? '')), 'resultat' => 'refuse', 'motif' => 'code SMS refusé' . (tfbmCodeErreur($c) !== '' ? ' (' . tfbmCodeErreur($c) . ')' : '')]);
        }
        http_response_code($code === 0 ? 502 : ($code === 429 ? 429 : 401));
        return ['error' => tfbmMotif($code, $c)];
    }
    if ($path === '/acces/magasin/sms') {
        $ch = trim((string) ($b['challenge'] ?? ''));
        if ($ch === '') { http_response_code(422); return ['error' => 'Le code SMS en cours est perdu : recommencez la connexion.']; }
        [$code, $c] = tfbmPost('/panel/auth/resend', ['challenge' => $ch]);
        if ($code >= 200 && $code < 300) { return ['ok' => true]; }
        http_response_code($code === 0 ? 502 : ($code === 429 ? 429 : 422));
        return ['error' => tfbmMotif($code, $c)];
    }
    http_response_code(404);
    return ['error' => 'route inconnue'];
}

/* ── Les minutes ──────────────────────────────────────────────────────────────────────────────────────────────── */

/**
 * POST /dashboard/presence {shop, page} : une minute d'usage du dashboard par sa session de magasin. La garde a déjà
 * vérifié que `shop` est celui de la session ; le siège, le banc ouvert et une autre session ne comptent rien.
 */
function amgPresence(): array
{
    $b = body();
    $m = accesMagasinSession();
    if ($m === null || (string) ($b['shop'] ?? '') !== $m['shop']) { return ['ok' => true, 'compte' => false]; }
    amgTables();
    [$jour, $minute] = amgMinute();
    Db::exec('INSERT IGNORE INTO panel_usage_minute (shop, jour, minute, page, sid) VALUES (?, ?, ?, ?, ?)', [(int) $m['shop'], $jour, $minute, amgPage($b['page'] ?? ''), $m['sid']]);
    Db::exec('UPDATE panel_acces_connexion SET derniere = NOW() WHERE id = ?', [$m['sid']]);
    return ['ok' => true, 'compte' => true];
}

function amgPresenceRoute(string $method, string $path): ?array
{
    if ($path !== '/dashboard/presence') { return null; }
    if ($method !== 'POST') { http_response_code(405); return ['error' => 'POST attendu']; }
    return amgPresence();
}
