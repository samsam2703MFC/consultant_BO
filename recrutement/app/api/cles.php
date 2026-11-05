<?php
declare(strict_types=1);

/**
 * crm_keys — les clés d'intégration du CRM, rangées DANS LA BASE avec leur valeur (client, 5 nov. 2026 :
 * « la table avec les clés d'intégration en crm_keys », puis « les clés doivent être dans la base, table
 * avec la valeur des clés »). COPIE IDENTIQUE dans app/crm/api/lib/cles.php, app/api/cles.php et
 * app/franchise/api/cles.php (tools/check-traduction.sh) : les trois applications lisent les mêmes clés.
 *
 * Une ligne par clé : name, value (la clé elle-même), hint (quatre derniers caractères), integration,
 * updated_at / updated_by. Aucun fichier à garder à côté : la base suffit (sa sauvegarde emporte les clés).
 * La valeur ne part jamais au navigateur (l'écran ne montre que l'indice).
 *
 * Reprise : la première version (même jour) chiffrait la valeur (colonne ciphertext « g1: », AES-256-GCM,
 * clé maîtresse dans /var/www/crm/prive/cles.key). Une ligne encore chiffrée est déchiffrée une fois (si le
 * fichier se lit) et sa valeur écrite dans value (cles_dechiffrer_tout).
 *
 * Lecture : les lecteurs de réglages (setting() des trois applications, sms.php, traduction.php,
 * mailer.php) demandent d'abord cles_lire() pour un nom de CLES_NOMS, puis crm_settings. Écriture :
 * cles_ecrire(), puis la ligne de crm_settings est retirée.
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

/** Ancienne version seulement : le fichier de la clé maîtresse qui chiffrait les premières lignes. */
function cles_fichier(): string
{
    $e = getenv('CRM_KEYS_FILE');
    if (is_string($e) && $e !== '') return $e;
    if (is_dir('/var/www')) return '/var/www/crm/prive/cles.key';
    return rtrim(sys_get_temp_dir(), '/') . '/atelierby-crm-cles.key';
}

/** Ancienne version seulement : la clé maîtresse (32 octets) pour relire une ligne chiffrée ; null = illisible. */
function cles_maitresse(): ?string
{
    static $k = false;
    if ($k !== false) return $k;
    $f = cles_fichier();
    $c = is_readable($f) ? trim((string) @file_get_contents($f)) : '';
    $b = strlen($c) === 64 && ctype_xdigit($c) ? hex2bin($c) : base64_decode($c, true);
    return $k = (is_string($b) && strlen($b) === 32) ? $b : null;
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
        value TEXT NULL,
        hint VARCHAR(12) NULL,
        integration VARCHAR(60) NULL,
        updated_at DATETIME NOT NULL,
        updated_by VARCHAR(160) NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Table de la première version : colonne value ajoutée, ciphertext rendue facultative puis vidée.
    try {
        $cols = $pdo->query('SHOW COLUMNS FROM crm_keys')->fetchAll(PDO::FETCH_COLUMN);
        if (!in_array('value', $cols, true)) $pdo->exec('ALTER TABLE crm_keys ADD COLUMN value TEXT NULL AFTER name');
        if (in_array('ciphertext', $cols, true)) {
            $pdo->exec('ALTER TABLE crm_keys MODIFY ciphertext TEXT NULL');
            cles_dechiffrer_tout($pdo);
        }
    } catch (Throwable $e) { error_log('crm keys: ' . $e->getMessage()); }
}

/** Chaque ligne encore chiffrée reçoit sa valeur en clair (vérifiée), puis son chiffré est retiré. */
function cles_dechiffrer_tout(PDO $pdo): array
{
    $bilan = ['passees' => [], 'illisibles' => []];
    // Une table créée par cette version n'a pas de colonne ciphertext : rien à déchiffrer.
    try { if (!$pdo->query("SHOW COLUMNS FROM crm_keys LIKE 'ciphertext'")->fetch()) return $bilan; } catch (Throwable $e) { return $bilan; }
    $rows = $pdo->query("SELECT name, ciphertext FROM crm_keys WHERE (value IS NULL OR value = '') AND ciphertext IS NOT NULL AND ciphertext <> ''")->fetchAll(PDO::FETCH_ASSOC);
    $up = $pdo->prepare('UPDATE crm_keys SET value = ?, ciphertext = NULL WHERE name = ?');
    foreach ($rows as $r) {
        $v = cles_dechiffrer((string) $r['ciphertext'], (string) $r['name']);
        if ($v === null) { $bilan['illisibles'][] = (string) $r['name']; continue; }
        $up->execute([$v, (string) $r['name']]);
        $bilan['passees'][] = (string) $r['name'];
    }
    if ($bilan['illisibles']) error_log('crm keys: lignes chiffrées illisibles (clé maîtresse ' . cles_fichier() . ') : ' . implode(', ', $bilan['illisibles']));
    return $bilan;
}

/** Toutes les clés (nom → valeur), une lecture par requête ; $oublier vide le cache. */
function cles_toutes(PDO $pdo, bool $oublier = false): array
{
    static $cache = null;
    if ($oublier) { $cache = null; return []; }
    if ($cache !== null) return $cache;
    $cache = [];
    try {
        cles_schema($pdo);
        foreach ($pdo->query("SELECT name, value FROM crm_keys WHERE value IS NOT NULL AND value <> ''")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $cache[(string) $r['name']] = (string) $r['value'];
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

/** Écrit une clé dans crm_keys et retire sa copie de crm_settings. Vide = retirée. */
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
    $pdo->prepare('INSERT INTO crm_keys (name, value, hint, integration, updated_at, updated_by) VALUES (?,?,?,?,NOW(),?)
        ON DUPLICATE KEY UPDATE value = VALUES(value), hint = VALUES(hint), integration = VALUES(integration), updated_at = NOW(), updated_by = VALUES(updated_by)')
        ->execute([$nom, $valeur, cles_indice($valeur), CLES_NOMS[$nom], mb_substr($par, 0, 160)]);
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
 * Reprise (drapeau cles_2026_11b) : chaque clé de CLES_NOMS encore dans crm_settings passe dans crm_keys,
 * relue avant d'effacer la ligne de crm_settings. Les lignes chiffrées de la première version sont
 * déchiffrées par cles_schema.
 */
function cles_migrer(PDO $pdo): array
{
    try {
        $f = $pdo->query("SELECT svalue FROM crm_settings WHERE skey = 'cles_2026_11b'")->fetchColumn();
        if ($f !== false && $f !== null && $f !== '') return ['deja' => true];
    } catch (Throwable $e) { return ['erreur' => 'crm_settings illisible']; }
    cles_schema($pdo);
    $bilan = ['passees' => [], 'echecs' => []];
    $st = $pdo->prepare('SELECT svalue FROM crm_settings WHERE skey = ?');
    foreach (array_keys(CLES_NOMS) as $nom) {
        $st->execute([$nom]);
        $v = $st->fetchColumn();
        if ($v === false || $v === null || trim((string) $v) === '') continue;
        if (cles_lire($pdo, $nom) !== null) { $bilan['echecs'][] = $nom . ' (déjà dans crm_keys, réglage gardé)'; continue; }
        $ok = cles_ecrire($pdo, $nom, (string) $v, 'reprise') && cles_lire($pdo, $nom) === (string) $v;
        if ($ok) $bilan['passees'][] = $nom; else $bilan['echecs'][] = $nom;
    }
    $bilan['illisibles'] = cles_dechiffrer_tout($pdo)['illisibles'];
    $pdo->prepare("INSERT INTO crm_settings (skey, svalue) VALUES ('cles_2026_11b', ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)")
        ->execute([json_encode(['le' => date('Y-m-d H:i:s')] + $bilan, JSON_UNESCAPED_UNICODE)]);
    return $bilan;
}
