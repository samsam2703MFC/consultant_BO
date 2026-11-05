<?php
declare(strict_types=1);

/**
 * crm_keys — les clés d'intégration du CRM, chiffrées (client, 5 nov. 2026 : « la table avec les clés
 * d'intégration en crm_keys »). COPIE IDENTIQUE dans app/crm/api/lib/cles.php, app/api/cles.php et
 * app/franchise/api/cles.php (tools/check-traduction.sh) : les trois applications lisent les mêmes clés.
 *
 * Même principe que Social & Ads (mar_keys) : AES-256-GCM (préfixe « g1: »), données associées
 * « crm_keys:<nom> », clé maîtresse de 32 octets dans un FICHIER hors du site — CRM_KEYS_FILE, sinon
 * /var/www/crm/prive/cles.key (créé par le CRM au premier besoin ; le dossier « prive » appartient à
 * www-data). Sans clé maîtresse lisible, rien n'est chiffré : la valeur reste dans crm_settings, comme
 * avant (rien ne se perd, l'écran le dit).
 *
 * Lecture : les lecteurs de réglages (setting() des trois applications, sms.php, traduction.php,
 * mailer.php) demandent d'abord cles_lire() pour un nom de CLES_NOMS, puis crm_settings. Écriture
 * (CRM seulement) : cles_ecrire(), puis la ligne de crm_settings est retirée.
 */

const CLES_NOMS = [
    // Formulaires Meta (leads) et Publicités Meta
    'meta_app_secret' => 'Formulaires Meta', 'meta_page_token' => 'Formulaires Meta', 'meta_verify_token' => 'Formulaires Meta',
    'meta_ads_app_secret' => 'Publicités Meta', 'meta_ads_system_token' => 'Publicités Meta',
    // Messagerie, SMS, IA, Google, DocuSign
    'smtp_pass' => 'E-mail (SMTP)', 'imap_pass' => 'E-mail (IMAP)', 'smsapi_token' => 'SMS (SMSAPI)',
    'anthropic_api_key' => 'IA (Anthropic)', 'scouting_google_key' => 'Google Places (Scouting)',
    'google_service_account_json' => 'Google Agenda', 'docusign_integration_key' => 'DocuSign', 'docusign_private_key' => 'DocuSign',
    // secrets internes (jetons, signatures de liens)
    'cron_token' => 'Interne · cron', 'nl_cle' => 'Interne · newsletters', 'cdn_cle' => 'Interne · countdown',
    'sms_reponse_cle' => 'Interne · réponses SMS', 'vapid_private' => 'Interne · notifications',
];

function cles_est(string $nom): bool { return isset(CLES_NOMS[$nom]); }

function cles_fichier(): string
{
    $e = getenv('CRM_KEYS_FILE');
    if (is_string($e) && $e !== '') return $e;
    // Sur le serveur : TOUJOURS le dossier privé du CRM. S'il manque, pas de clé maîtresse (les clés restent
    // dans crm_settings) — jamais le dossier temporaire, vidé au redémarrage : les clés seraient perdues.
    if (is_dir('/var/www')) return '/var/www/crm/prive/cles.key';
    return rtrim(sys_get_temp_dir(), '/') . '/atelierby-crm-cles.key';   // poste de développement
}

/** La clé maîtresse (32 octets) ; $creer : la crée si le fichier n'existe pas (CRM). null = indisponible. */
function cles_maitresse(bool $creer = false): ?string
{
    static $k = false;
    if ($k !== false && ($k !== null || !$creer)) return $k;
    $f = cles_fichier();
    if (!is_file($f) && $creer) {
        $dir = dirname($f);
        if (is_dir($dir) && is_writable($dir)) {
            $old = umask(0027);
            @file_put_contents($f, bin2hex(random_bytes(32)) . "\n", LOCK_EX);
            umask($old);
            @chmod($f, 0640);
        }
    }
    $c = is_readable($f) ? trim((string) @file_get_contents($f)) : '';
    $b = strlen($c) === 64 && ctype_xdigit($c) ? hex2bin($c) : base64_decode($c, true);
    return $k = (is_string($b) && strlen($b) === 32) ? $b : null;
}

function cles_chiffrer(string $clair, string $nom): ?string
{
    $k = cles_maitresse(true);
    if ($k === null) return null;
    $iv = random_bytes(12); $tag = '';
    $ct = openssl_encrypt($clair, 'aes-256-gcm', $k, OPENSSL_RAW_DATA, $iv, $tag, 'crm_keys:' . $nom, 16);
    return $ct === false ? null : 'g1:' . base64_encode($iv . $tag . $ct);
}

function cles_dechiffrer(string $chiffre, string $nom): ?string
{
    $k = cles_maitresse();
    if ($k === null || strncmp($chiffre, 'g1:', 3) !== 0) return null;
    $raw = base64_decode(substr($chiffre, 3), true);
    if ($raw === false || strlen($raw) <= 28) return null;
    $p = openssl_decrypt(substr($raw, 28), 'aes-256-gcm', $k, OPENSSL_RAW_DATA, substr($raw, 0, 12), substr($raw, 12, 16), 'crm_keys:' . $nom);
    return $p === false ? null : $p;
}

function cles_schema(PDO $pdo): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    $pdo->exec("CREATE TABLE IF NOT EXISTS crm_keys (
        name VARCHAR(80) NOT NULL PRIMARY KEY,
        ciphertext TEXT NOT NULL,
        hint VARCHAR(12) NULL,
        integration VARCHAR(60) NULL,
        updated_at DATETIME NOT NULL,
        updated_by VARCHAR(160) NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** Toutes les clés lisibles (nom → valeur), une lecture par requête ; $oublier vide le cache. */
function cles_toutes(PDO $pdo, bool $oublier = false): array
{
    static $cache = null;
    if ($oublier) { $cache = null; return []; }
    if ($cache !== null) return $cache;
    $cache = [];
    try {
        foreach ($pdo->query('SELECT name, ciphertext FROM crm_keys')->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $v = cles_dechiffrer((string) $r['ciphertext'], (string) $r['name']);
            if ($v !== null) $cache[(string) $r['name']] = $v;
        }
    } catch (Throwable $e) { /* table absente : pas encore de clé */ }
    return $cache;
}

/** La valeur d'une clé de crm_keys, null si absente (le lecteur passe alors à crm_settings). */
function cles_lire(PDO $pdo, string $nom): ?string
{
    if (!cles_est($nom)) return null;
    $v = cles_toutes($pdo)[$nom] ?? null;
    return ($v === null || $v === '') ? null : $v;
}

/** L'indice affiché à l'écran : les quatre derniers caractères. */
function cles_indice(string $v): string
{
    $v = trim($v);
    return strlen($v) >= 8 ? '…' . substr($v, -4) : '…';
}

/**
 * Écrit une clé chiffrée et retire sa copie de crm_settings. Vide = retirée. Faux = pas de clé
 * maîtresse : l'appelant garde l'ancien chemin (crm_settings).
 */
function cles_ecrire(PDO $pdo, string $nom, string $valeur, string $par = ''): bool
{
    if (!cles_est($nom)) return false;
    cles_schema($pdo);
    if (trim($valeur) === '') {
        $pdo->prepare('DELETE FROM crm_keys WHERE name = ?')->execute([$nom]);
        $pdo->prepare('DELETE FROM crm_settings WHERE skey = ?')->execute([$nom]);
        cles_toutes($pdo, true);
        return true;
    }
    $c = cles_chiffrer($valeur, $nom);
    if ($c === null || cles_dechiffrer($c, $nom) !== $valeur) return false;
    $pdo->prepare('INSERT INTO crm_keys (name, ciphertext, hint, integration, updated_at, updated_by) VALUES (?,?,?,?,NOW(),?)
        ON DUPLICATE KEY UPDATE ciphertext = VALUES(ciphertext), hint = VALUES(hint), integration = VALUES(integration), updated_at = NOW(), updated_by = VALUES(updated_by)')
        ->execute([$nom, $c, cles_indice($valeur), CLES_NOMS[$nom], mb_substr($par, 0, 160)]);
    $pdo->prepare('DELETE FROM crm_settings WHERE skey = ?')->execute([$nom]);
    cles_toutes($pdo, true);
    return true;
}

/** La liste pour l'écran : nom, intégration, indice, date, auteur — jamais une valeur. */
function cles_liste(PDO $pdo): array
{
    cles_schema($pdo);
    $out = [];
    foreach ($pdo->query('SELECT name, hint, integration, updated_at, updated_by FROM crm_keys ORDER BY integration, name')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $out[] = ['nom' => (string) $r['name'], 'integration' => (string) ($r['integration'] ?? ''), 'indice' => (string) ($r['hint'] ?? ''),
            'le' => (string) $r['updated_at'], 'par' => (string) ($r['updated_by'] ?? ''), 'lisible' => array_key_exists((string) $r['name'], cles_toutes($pdo))];
    }
    return $out;
}

/**
 * Reprise UNE fois (drapeau cles_2026_11) : chaque clé de CLES_NOMS encore en clair dans crm_settings
 * passe dans crm_keys (vérifiée en la relisant), puis sa ligne de crm_settings est retirée. Sans clé
 * maîtresse : rien ne bouge, on réessaie au passage suivant.
 */
function cles_migrer(PDO $pdo): array
{
    try {
        $f = $pdo->query("SELECT svalue FROM crm_settings WHERE skey = 'cles_2026_11'")->fetchColumn();
        if ($f !== false && $f !== null && $f !== '') return ['deja' => true];
    } catch (Throwable $e) { return ['erreur' => 'crm_settings illisible']; }
    if (cles_maitresse(true) === null) return ['erreur' => 'clé maîtresse indisponible (' . cles_fichier() . ')'];
    cles_schema($pdo);
    $bilan = ['passees' => [], 'echecs' => []];
    $st = $pdo->prepare('SELECT svalue FROM crm_settings WHERE skey = ?');
    foreach (array_keys(CLES_NOMS) as $nom) {
        $st->execute([$nom]);
        $v = $st->fetchColumn();
        if ($v === false || $v === null || trim((string) $v) === '') continue;
        if (cles_ecrire($pdo, $nom, (string) $v, 'reprise')) $bilan['passees'][] = $nom; else $bilan['echecs'][] = $nom;
    }
    $pdo->prepare("INSERT INTO crm_settings (skey, svalue) VALUES ('cles_2026_11', ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)")
        ->execute([json_encode(['le' => date('Y-m-d H:i:s')] + $bilan, JSON_UNESCAPED_UNICODE)]);
    return $bilan;
}
