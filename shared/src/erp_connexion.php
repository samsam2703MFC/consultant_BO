<?php
declare(strict_types=1);

/**
 * La connexion commune des consultants du siège (12/12/2026, Sam : « un log in général pour tous les consultants, une
 * matrice de quel consultant a accès à quel portail ; l'accès sera le numéro de téléphone et on envoie un SMS de
 * connexion »). Spec : consultant_BO/docs/superpowers/specs/2026-12-12-connexion-commune-design.md.
 *
 * COPIE IDENTIQUE à deux endroits de consultant_BO (comme cles.php) :
 *   shared/src/erp_connexion.php                    (cockpit, Formation, Commercial, Troop)
 *   recrutement/app/crm/api/lib/erp_connexion.php   (CRM ; son dépôt, atelier-espace-candidat, jusqu'au 12/12/2026)
 * Vérifiée par shared/bin/tests_connexion.php (cockpit) et recrutement/tools/check-traduction.sh (CRM, à chaque mise
 * en ligne). Chaque fonction reçoit sa connexion PDO : ni Db, ni db(), ni réglage d'un autre portail.
 *
 * Tables `erp_` (communes à tout l'ERP, base commune) :
 *   erp_comptes            un consultant : nom, mobile (E.164, unique), e-mail, portails, administrateur, actif
 *   erp_connexion_codes    un SMS envoyé : empreintes du code et du lien, fin (15 min), essais
 *   erp_sessions           une session par appareil : empreinte du secret du cookie erp_s (domaine parent depuis le
 *                          18/12/2026 : atelierby.be, www et crm la partagent ; propre à l'hôte sur une IP), fin (24 h)
 *   erp_tickets            le passage d'un hôte à l'autre : empreinte, fin (60 s), un seul usage
 *   erp_connexion_essais   les freins (téléphone, adresse IP)
 *   erp_connexion_reglages telephone_seule (1 = les anciennes connexions du siège sont refusées)
 * Les fins (expire, session_expire, quand) sont des secondes depuis 1970 : le cockpit, le CRM et Troop n'ont pas
 * forcément le même fuseau PHP ; les dates lisibles (cree_le, derniere_connexion…) restent des DATETIME.
 */

// Les Investisseurs entrent dans la matrice le 02/01/2027 (Sam : « dans la matrice ») : une colonne de plus, et une
// porte de la page d'accueil. La gestion (/invest/gestion) garde sa propre garde — la session du siège, pas ce droit.
const ERPC_PORTAILS = ['marketing', 'recrutement', 'formation', 'ouvertures', 'pilotage', 'agents', 'commercial', 'invest'];
const ERPC_COOKIE = 'erp_s';
const ERPC_SESSION = 86400;   // 24 h
const ERPC_TICKET = 60;       // 1 min

function erpc_maintenant(int $t = 0): string { return date('Y-m-d H:i:s', $t ?: time()); }

function erpc_schema(PDO $pdo): void
{
    static $fait = [];
    $k = spl_object_id($pdo);
    if (isset($fait[$k])) { return; }
    // Les tables sont là (créées ensemble) : une lecture, pas six CREATE à chaque requête.
    try { $pdo->query('SELECT 1 FROM erp_connexion_reglages LIMIT 1'); $fait[$k] = true; return; } catch (Throwable $e) { /* à créer */ }
    $lite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
    $id = $lite ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY';
    $fin = $lite ? '' : ' DEFAULT CHARSET=utf8mb4';
    $pdo->exec("CREATE TABLE IF NOT EXISTS erp_comptes (id $id, nom VARCHAR(120) NOT NULL DEFAULT '',
        telephone VARCHAR(20) NOT NULL UNIQUE, email VARCHAR(190) NOT NULL DEFAULT '', portails VARCHAR(255) NOT NULL DEFAULT '',
        admin TINYINT NOT NULL DEFAULT 0, actif TINYINT NOT NULL DEFAULT 1, cree_le DATETIME NULL, cree_par VARCHAR(120) NULL,
        maj_le DATETIME NULL, maj_par VARCHAR(120) NULL, derniere_connexion DATETIME NULL, dernier_portail VARCHAR(20) NULL)$fin");
    $pdo->exec("CREATE TABLE IF NOT EXISTS erp_connexion_codes (id $id, compte_id INT NOT NULL, code_hash CHAR(64) NOT NULL,
        lien_hash CHAR(64) NOT NULL, expire BIGINT NOT NULL, essais INT NOT NULL DEFAULT 0, utilise_le DATETIME NULL,
        cree_le DATETIME NULL, ip VARCHAR(64) NULL, retour VARCHAR(500) NULL)$fin");
    $pdo->exec("CREATE TABLE IF NOT EXISTS erp_sessions (id $id, jeton_hash CHAR(64) NOT NULL, compte_id INT NOT NULL,
        hote VARCHAR(190) NOT NULL DEFAULT '', expire BIGINT NOT NULL, cree_le DATETIME NULL, vu_le DATETIME NULL,
        ua VARCHAR(255) NULL)$fin");
    $pdo->exec("CREATE TABLE IF NOT EXISTS erp_tickets (id $id, ticket_hash CHAR(64) NOT NULL UNIQUE, compte_id INT NOT NULL,
        session_expire BIGINT NOT NULL, session_id INT NOT NULL DEFAULT 0, expire BIGINT NOT NULL, utilise_le DATETIME NULL)$fin");
    $pdo->exec("CREATE TABLE IF NOT EXISTS erp_connexion_essais (id $id, cle VARCHAR(80) NOT NULL, quand BIGINT NOT NULL)$fin");
    $pdo->exec("CREATE TABLE IF NOT EXISTS erp_connexion_reglages (cle VARCHAR(60) NOT NULL PRIMARY KEY,
        valeur VARCHAR(255) NOT NULL DEFAULT '', maj_le DATETIME NULL, maj_par VARCHAR(120) NULL)$fin");
    foreach (['erp_sessions' => 'compte_id', 'erp_connexion_codes' => 'compte_id', 'erp_connexion_essais' => 'cle'] as $t => $c) {
        try { $pdo->exec("CREATE INDEX idx_{$t}_{$c} ON $t ($c)"); } catch (Throwable $e) { /* déjà là */ }
    }
    $fait[$k] = true;
}

/** Un numéro en E.164 (Belgique par défaut : 0471… → +32471…), ou '' s'il n'en a pas la forme. */
function erpc_telephone(string $t): string
{
    $c = preg_replace('/[^\d+]/', '', $t) ?? '';
    if (str_starts_with($c, '00')) { $c = '+' . substr($c, 2); }
    elseif (str_starts_with($c, '0')) { $c = '+32' . substr($c, 1); }
    elseif ($c !== '' && $c[0] !== '+') { $c = '+' . $c; }
    return preg_match('/^\+\d{8,15}$/', $c) ? $c : '';
}

function erpc_ligne(?array $r): ?array
{
    if (!$r) { return null; }
    $r['id'] = (int) $r['id'];
    $r['portails'] = array_values(array_intersect(ERPC_PORTAILS, explode(',', (string) $r['portails'])));
    $r['admin'] = (int) $r['admin'] === 1;
    $r['actif'] = (int) $r['actif'] === 1;
    return $r;
}

function erpc_compte(PDO $pdo, int $id): ?array
{
    erpc_schema($pdo);
    $st = $pdo->prepare('SELECT * FROM erp_comptes WHERE id = ?');
    $st->execute([$id]);
    return erpc_ligne($st->fetch() ?: null);
}

function erpc_compte_par_tel(PDO $pdo, string $tel): ?array
{
    erpc_schema($pdo);
    $tel = erpc_telephone($tel);
    if ($tel === '') { return null; }
    $st = $pdo->prepare('SELECT * FROM erp_comptes WHERE telephone = ?');
    $st->execute([$tel]);
    return erpc_ligne($st->fetch() ?: null);
}

function erpc_permis(?array $compte, string $portail): bool
{
    return $compte !== null && !empty($compte['actif']) && in_array($portail, (array) ($compte['portails'] ?? []), true);
}

/** La fermeture du siège ne joue que si un administrateur actif existe : personne n'est enfermé dehors. */
function erpc_fermeture(PDO $pdo): bool
{
    erpc_schema($pdo);
    return (int) $pdo->query('SELECT COUNT(*) FROM erp_comptes WHERE admin = 1 AND actif = 1')->fetchColumn() > 0;
}

function erpc_https(): bool
{
    return (($_SERVER['HTTPS'] ?? '') !== '' && ($_SERVER['HTTPS'] ?? '') !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

/**
 * Le domaine parent de l'hôte (crm.atelierby.be → atelierby.be) ; '' pour une adresse IP, en local ou un nom illisible.
 * Tiré de la requête, jamais écrit en dur.
 *
 * Le cookie erp_s ne s'y pose PLUS (02/01/2027, Sam : « retirer le multi-connexion entre les portails ») : posé pour le
 * domaine parent le 18/12/2026, il valait d'un coup sur atelierby.be, www, crm et invest — c'était lui, le saut d'un
 * portail à l'autre sans se reconnecter. Il reste propre à l'hôte. Cette fonction sert encore à deux choses : effacer
 * l'ancien cookie du domaine chez ceux qui le portent (erpc_cookie), et dire si un hôte est du même domaine, ce qui
 * décide des adresses de retour acceptées (erpc_meme_domaine).
 */
function erpc_domaine_cookie(): string
{
    $h = preg_replace('/:\d+$/', '', erpc_hote());
    if (!is_string($h) || !preg_match('/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,63}$/', $h)) { return ''; }
    return implode('.', array_slice(explode('.', $h), -2));
}

/** Cet hôte (sans port) est-il celui de la requête, ou un hôte du même domaine que le cookie ? */
function erpc_meme_domaine(string $hote): bool
{
    $h = strtolower(preg_replace('/:\d+$/', '', $hote) ?? '');
    if ($h === '') { return false; }
    if ($h === preg_replace('/:\d+$/', '', erpc_hote())) { return true; }
    $d = erpc_domaine_cookie();
    return $d !== '' && ($h === $d || str_ends_with($h, '.' . $d)) && (bool) preg_match('/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,63}$/', $h);
}

function erpc_cookie(string $valeur, int $exp): void
{
    if (PHP_SAPI !== 'cli' && !headers_sent()) {
        $opts = ['expires' => $exp, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => erpc_https()];
        // Le cookie du domaine parent (18/12/2026 au 02/01/2027) est effacé chez ceux qui le portent encore : sans cela
        // le navigateur enverrait les deux, PHP ne garderait que le premier, et le saut durerait jusqu'à son expiration.
        $d = erpc_domaine_cookie();
        if ($d !== '') { setcookie(ERPC_COOKIE, '', ['expires' => 1, 'domain' => $d] + $opts); }
        setcookie(ERPC_COOKIE, $valeur, $opts);
    }
    if ($valeur === '') { unset($_COOKIE[ERPC_COOKIE]); } else { $_COOKIE[ERPC_COOKIE] = $valeur; }
}

/**
 * Les valeurs du cookie erp_s que la requête porte : celle de $_COOKIE, puis toutes celles de l'en-tête Cookie (un
 * navigateur qui a l'ancien cookie de l'hôte et le nouveau du domaine envoie les deux ; PHP ne garde que le premier).
 */
function erpc_cookies(): array
{
    $v = [];
    if (($_COOKIE[ERPC_COOKIE] ?? '') !== '') { $v[] = (string) $_COOKIE[ERPC_COOKIE]; }
    foreach (explode(';', (string) ($_SERVER['HTTP_COOKIE'] ?? '')) as $morceau) {
        $kv = explode('=', trim($morceau), 2);
        if (count($kv) === 2 && $kv[0] === ERPC_COOKIE && $kv[1] !== '') { $v[] = urldecode($kv[1]); }
    }
    return array_values(array_unique($v));
}

function erpc_hote(): string { return strtolower(substr((string) ($_SERVER['HTTP_HOST'] ?? ''), 0, 190)); }

/** Ouvre une session sur cet appareil (cookie erp_s), jusqu'à $expire (timestamp). */
function erpc_session_ouvrir(PDO $pdo, int $compteId, int $expire): void
{
    erpc_schema($pdo);
    $secret = bin2hex(random_bytes(24));
    $pdo->prepare('INSERT INTO erp_sessions (jeton_hash, compte_id, hote, expire, cree_le, vu_le, ua) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([hash('sha256', $secret), $compteId, erpc_hote(), $expire, erpc_maintenant(), erpc_maintenant(),
            substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255)]);
    erpc_cookie($pdo->lastInsertId() . '.' . $secret, $expire);
    $pdo->prepare('UPDATE erp_comptes SET derniere_connexion = ? WHERE id = ?')->execute([erpc_maintenant(), $compteId]);
}

/** Le compte de la session erp_s (+ session_id, session_expire), ou null : inconnue, expirée, compte inactif. */
function erpc_session(PDO $pdo): ?array
{
    foreach (erpc_cookies() as $c) {
        if (!preg_match('/^(\d{1,12})\.([a-f0-9]{48})$/', $c, $m)) { continue; }
        erpc_schema($pdo);
        $st = $pdo->prepare('SELECT * FROM erp_sessions WHERE id = ?');
        $st->execute([(int) $m[1]]);
        $s = $st->fetch();
        if (!$s || !hash_equals((string) $s['jeton_hash'], hash('sha256', $m[2])) || (int) $s['expire'] <= time()) { continue; }
        $compte = erpc_compte($pdo, (int) $s['compte_id']);
        if (!$compte || !$compte['actif']) { return null; }
        if (strtotime((string) $s['vu_le']) < time() - 300) {
            $pdo->prepare('UPDATE erp_sessions SET vu_le = ? WHERE id = ?')->execute([erpc_maintenant(), (int) $s['id']]);
            // Le cookie est reposé (au plus toutes les 5 min) : un ancien cookie du domaine parent redevient propre à
            // l'hôte, sans que personne ait à se reconnecter pour autant.
            if (erpc_domaine_cookie() !== '') { erpc_cookie($c, (int) $s['expire']); }
        }
        return $compte + ['session_id' => (int) $s['id'], 'session_expire' => (int) $s['expire']];
    }
    return null;
}

/** Ferme la session de cet appareil — toutes celles des cookies qu'il porte — et retire le cookie. */
function erpc_sortir(PDO $pdo): void
{
    $fermees = [];
    while (($s = erpc_session($pdo)) !== null && !in_array($s['session_id'], $fermees, true)) {
        $pdo->prepare('DELETE FROM erp_sessions WHERE id = ?')->execute([$s['session_id']]);
        $fermees[] = $s['session_id'];
    }
    erpc_cookie('', time() - 3600);
}

/** La session d'origine d'un ticket existe-t-elle encore (pas fermée, pas expirée) ? Le CRM la relit à chaque requête. */
function erpc_session_existe(PDO $pdo, int $sessionId): bool
{
    erpc_schema($pdo);
    $st = $pdo->prepare('SELECT COUNT(*) FROM erp_sessions WHERE id = ? AND expire > ?');
    $st->execute([$sessionId, time()]);
    return (int) $st->fetchColumn() > 0;
}

/** Toutes les sessions d'un consultant (« Se déconnecter partout », compte désactivé). */
function erpc_sorties(PDO $pdo, int $compteId): int
{
    erpc_schema($pdo);
    $st = $pdo->prepare('DELETE FROM erp_sessions WHERE compte_id = ?');
    $st->execute([$compteId]);
    return $st->rowCount();
}

function erpc_aleatoire(int $octets = 24): string { return rtrim(strtr(base64_encode(random_bytes($octets)), '+/', '-_'), '='); }

/** Un ticket d'une minute pour passer à un autre hôte ; la session qu'il ouvrira finit avec celle d'origine. */
function erpc_ticket_creer(PDO $pdo, int $compteId, int $sessionExpire, int $sessionId = 0): string
{
    erpc_schema($pdo);
    $t = erpc_aleatoire(24);
    $pdo->prepare('INSERT INTO erp_tickets (ticket_hash, compte_id, session_expire, session_id, expire) VALUES (?, ?, ?, ?, ?)')
        ->execute([hash('sha256', $t), $compteId, $sessionExpire, $sessionId, time() + ERPC_TICKET]);
    return $t;
}

/** Consomme un ticket (un seul usage, une minute) : ['compte' => …, 'session_expire' => timestamp, 'session_id' => …], ou null. */
function erpc_ticket_echanger(PDO $pdo, string $ticket): ?array
{
    if (!preg_match('/^[A-Za-z0-9_-]{20,64}$/', $ticket)) { return null; }
    erpc_schema($pdo);
    $h = hash('sha256', $ticket);
    $st = $pdo->prepare('UPDATE erp_tickets SET utilise_le = ? WHERE ticket_hash = ? AND utilise_le IS NULL AND expire > ?');
    $st->execute([erpc_maintenant(), $h, time()]);
    if ($st->rowCount() !== 1) { return null; }
    $st = $pdo->prepare('SELECT compte_id, session_expire, session_id FROM erp_tickets WHERE ticket_hash = ?');
    $st->execute([$h]);
    $r = $st->fetch();
    $compte = $r ? erpc_compte($pdo, (int) $r['compte_id']) : null;
    $fin = $r ? (int) $r['session_expire'] : 0;
    if (!$compte || !$compte['actif'] || $fin <= time()) { return null; }
    return ['compte' => $compte, 'session_expire' => $fin, 'session_id' => (int) $r['session_id']];
}

function erpc_reglage(PDO $pdo, string $cle): string
{
    erpc_schema($pdo);
    $st = $pdo->prepare('SELECT valeur FROM erp_connexion_reglages WHERE cle = ?');
    $st->execute([$cle]);
    $v = $st->fetchColumn();
    return $v === false ? '' : (string) $v;
}

function erpc_reglage_ecrire(PDO $pdo, string $cle, string $valeur, string $par): void
{
    erpc_schema($pdo);
    $pdo->prepare('DELETE FROM erp_connexion_reglages WHERE cle = ?')->execute([$cle]);
    $pdo->prepare('INSERT INTO erp_connexion_reglages (cle, valeur, maj_le, maj_par) VALUES (?, ?, ?, ?)')
        ->execute([$cle, $valeur, erpc_maintenant(), $par]);
}

/** 1 = les anciennes connexions du siège (mot de passe du cockpit, e-mail + mot de passe du CRM) sont refusées. */
function erpc_telephone_seule(PDO $pdo): bool
{
    try { return erpc_reglage($pdo, 'telephone_seule') === '1'; } catch (Throwable $e) { return false; }
}
