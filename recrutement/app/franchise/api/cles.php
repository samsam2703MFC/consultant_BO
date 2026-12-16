<?php
declare(strict_types=1);

/**
 * erp_cles — LA table des clés de tout l'ERP (client, 7 nov. 2026 : « les clés sont dans une table commune pour
 * tout l'ERP ; à part les clés, tous les portails doivent être indépendants »). COPIE IDENTIQUE dans
 * app/crm/api/lib/cles.php, app/api/cles.php et app/franchise/api/cles.php (tools/check-traduction.sh).
 *
 * Une ligne par clé : cle (clé primaire), valeur (la clé elle-même, en base : client, 5 nov. 2026 — « les clés
 * doivent être dans la base, table avec la valeur des clés »), secret (1 = jamais au navigateur ni dans un
 * journal ; 0 = l'identifiant d'une intégration partagée : adresse, n° d'application…), indice (quatre derniers
 * caractères d'un secret), portail (`commun` = une intégration partagée par les portails — Meta, e-mail, SMS,
 * IA, Google, TF Buddy, Cockpit ; `rec` = un secret propre au Recrutement ; `mar`, `pil`, `frm` pour les
 * autres), integration (libellé), maj_le / maj_par. Les autres portails lisent les clés `commun` par leur nom ;
 * aucun ne lit la table de réglages d'un autre.
 *
 * Lecture : setting() des trois applications, sms_reglage(), tr_setting(), mailer.php demandent d'abord
 * cles_lire() pour un nom de CLES_NOMS ou CLES_PARTAGEES, puis crm_settings. Écriture : cles_ecrire(), puis la
 * ligne de crm_settings est retirée.
 *
 * Reprise (cles_erp_2026_11, une fois, sous verrou) : les lignes de crm_keys (la table du 5 nov.), les réglages
 * partagés de crm_settings et la connexion Meta de crm_meta_connexion passent dans erp_cles, relues avant
 * d'effacer l'original ; crm_keys est ensuite supprimée. Une ligne de crm_keys encore chiffrée (toute première
 * version, « g1: », clé maîtresse /var/www/crm/prive/cles.key) est déchiffrée au passage si le fichier se lit.
 */

/** Les secrets. */
const CLES_NOMS = [
    // Formulaires Meta (leads) — connexion partagée avec Social (Marketing) et MétaDonnée (Pilotage)
    'meta_app_secret' => 'Meta', 'meta_page_token' => 'Meta', 'meta_verify_token' => 'Meta', 'meta_system_token' => 'Meta',
    // la connexion commune d'avant le passage sur l'application de Social (« Revenir à l'application précédente »)
    'meta_avant_social' => 'Meta',
    // Publicités Meta du CRM
    'meta_ads_app_secret' => 'Publicités Meta', 'meta_ads_system_token' => 'Publicités Meta',
    // leur application d'avant le passage sur l'application commune (celle de Social), gardée une fois
    'meta_ads_avant_2026_11' => 'Publicités Meta',
    // Messagerie, SMS, IA, Google, DocuSign, TF Buddy, Cockpit
    'smtp_pass' => 'E-mail (SMTP)', 'imap_pass' => 'E-mail (IMAP)', 'smsapi_token' => 'SMS (SMSAPI)',
    'anthropic_api_key' => 'IA (Anthropic)', 'deepl_api_key' => 'Traduction (DeepL)', 'scouting_google_key' => 'Google Places',
    'google_service_account_json' => 'Google Agenda', 'docusign_integration_key' => 'DocuSign', 'docusign_private_key' => 'DocuSign',
    'tfbuddy_password' => 'TF Buddy',
    // le jeton de service entre portails (en-tête X-Service-Token des routes /integration/…)
    'erp_jeton_service' => 'Interne · entre portails',
    // secrets internes du Recrutement (jetons, signatures de liens)
    'cron_token' => 'Interne · cron', 'nl_cle' => 'Interne · newsletters', 'cdn_cle' => 'Interne · countdown',
    'sms_reponse_cle' => 'Interne · réponses SMS', 'vapid_private' => 'Interne · notifications',
];

/** Les identifiants des intégrations partagées (pas des secrets) : ils voyagent avec leur clé. */
const CLES_PARTAGEES = [
    'meta_app_id' => 'Meta', 'meta_page_id' => 'Meta', 'meta_callback_url' => 'Meta', 'meta_graph_version' => 'Meta',
    'meta_system_token_type' => 'Meta', 'meta_system_token_expire' => 'Meta',
    'meta_relais_social' => 'Meta', 'meta_relais_dernier' => 'Meta',
    'smtp_host' => 'E-mail (SMTP)', 'smtp_port' => 'E-mail (SMTP)', 'smtp_secure' => 'E-mail (SMTP)', 'smtp_user' => 'E-mail (SMTP)',
    'smtp_from' => 'E-mail (SMTP)', 'smtp_from_name' => 'E-mail (SMTP)',
    'tfbuddy_base' => 'TF Buddy', 'tfbuddy_phone' => 'TF Buddy',
    // les adresses publiques des API des portails (https par nom de domaine), écrites par chacun
    'rec_api_url' => 'Adresses des portails', 'pil_api_url' => 'Adresses des portails', 'mar_api_url' => 'Adresses des portails',
    // la page de Troop, le portail « Agents IA » (écrite par le Cockpit ; vide = /trooper/ du serveur du Cockpit)
    'tro_url' => 'Adresses des portails',
];

/** Les secrets propres au Recrutement (portail `rec`) ; tout le reste est `commun`. */
const CLES_REC = ['meta_ads_app_secret', 'meta_ads_system_token', 'meta_ads_avant_2026_11', 'imap_pass', 'google_service_account_json',
    'docusign_integration_key', 'docusign_private_key', 'cron_token', 'nl_cle', 'cdn_cle', 'sms_reponse_cle', 'vapid_private'];

function cles_est(string $nom): bool { return isset(CLES_NOMS[$nom]) || isset(CLES_PARTAGEES[$nom]); }
function cles_secret(string $nom): bool { return isset(CLES_NOMS[$nom]); }
function cles_portail(string $nom): string { return in_array($nom, CLES_REC, true) ? 'rec' : 'commun'; }
function cles_integration(string $nom): string { return CLES_NOMS[$nom] ?? CLES_PARTAGEES[$nom] ?? ''; }

/** Toute première version seulement : le fichier de la clé maîtresse qui chiffrait des lignes de crm_keys. */
function cles_fichier(): string
{
    $e = getenv('CRM_KEYS_FILE');
    if (is_string($e) && $e !== '') return $e;
    if (is_dir('/var/www')) return '/var/www/crm/prive/cles.key';
    return rtrim(sys_get_temp_dir(), '/') . '/atelierby-crm-cles.key';
}

function cles_dechiffrer(string $chiffre, string $nom): ?string
{
    static $k = false;
    if ($k === false) {
        $f = cles_fichier();
        $c = is_readable($f) ? trim((string) @file_get_contents($f)) : '';
        $b = strlen($c) === 64 && ctype_xdigit($c) ? hex2bin($c) : base64_decode($c, true);
        $k = (is_string($b) && strlen($b) === 32) ? $b : null;
    }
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
    $pdo->exec("CREATE TABLE IF NOT EXISTS erp_cles (
        cle VARCHAR(80) NOT NULL PRIMARY KEY,
        valeur MEDIUMTEXT NULL,
        secret TINYINT(1) NOT NULL DEFAULT 1,
        indice VARCHAR(12) NULL,
        portail VARCHAR(20) NOT NULL DEFAULT 'commun',
        integration VARCHAR(60) NULL,
        maj_le DATETIME NOT NULL,
        maj_par VARCHAR(160) NULL,
        INDEX idx_erp_cles_portail (portail)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

/** Le jeton de service entre portails : créé (64 caractères hexadécimaux) par le premier qui en a besoin. */
function cles_jeton_service(PDO $pdo): string
{
    $v = cles_lire($pdo, 'erp_jeton_service');
    if ($v !== null) return $v;
    cles_schema($pdo);
    $pdo->prepare("INSERT IGNORE INTO erp_cles (cle, valeur, secret, indice, portail, integration, maj_le, maj_par) VALUES ('erp_jeton_service', ?, 1, ?, 'commun', 'Interne · entre portails', NOW(), 'auto')")
        ->execute([$t = bin2hex(random_bytes(32)), cles_indice($t)]);
    cles_toutes($pdo, true);
    return (string) cles_lire($pdo, 'erp_jeton_service');
}

/** Vrai si la requête porte le jeton de service (en-tête X-Service-Token), comparé à temps constant. */
function cles_jeton_service_ok(PDO $pdo): bool
{
    $h = (string) ($_SERVER['HTTP_X_SERVICE_TOKEN'] ?? '');
    $v = cles_lire($pdo, 'erp_jeton_service');
    return $h !== '' && $v !== null && hash_equals($v, $h);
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
        cles_migrer_une_fois($pdo);
        foreach ($pdo->query("SELECT cle, valeur FROM erp_cles WHERE valeur IS NOT NULL AND valeur <> ''")->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $cache[(string) $r['cle']] = (string) $r['valeur'];
        }
    } catch (Throwable $e) { /* table absente : pas encore de clé */ }
    return $cache;
}

/** La valeur d'une clé, null si absente (le lecteur passe alors à crm_settings). */
function cles_lire(PDO $pdo, string $nom): ?string
{
    if (!cles_est($nom)) return null;
    $v = cles_toutes($pdo)[$nom] ?? null;
    return ($v === null || $v === '') ? null : $v;
}

/** Une ligne (valeur, maj_le, portail, maj_par), ou null. */
function cles_ligne(PDO $pdo, string $nom): ?array
{
    try {
        cles_schema($pdo);
        $st = $pdo->prepare('SELECT valeur, maj_le, portail, maj_par FROM erp_cles WHERE cle = ?');
        $st->execute([$nom]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        return $r ?: null;
    } catch (Throwable $e) { return null; }
}

/** L'indice affiché à l'écran : les quatre derniers caractères d'un secret. */
function cles_indice(string $v): string
{
    $v = trim($v);
    return strlen($v) >= 8 ? '…' . substr($v, -4) : '…';
}

/** Écrit une clé dans erp_cles et retire sa copie de crm_settings. Vide = retirée. Date et auteur ne bougent que si la valeur change. */
function cles_ecrire(PDO $pdo, string $nom, string $valeur, string $par = ''): bool
{
    if (!cles_est($nom)) return false;
    cles_schema($pdo);
    if (trim($valeur) === '') {
        $pdo->prepare('DELETE FROM erp_cles WHERE cle = ?')->execute([$nom]);
    } else {
        $sec = cles_secret($nom);
        $pdo->prepare('INSERT INTO erp_cles (cle, valeur, secret, indice, portail, integration, maj_le, maj_par) VALUES (?,?,?,?,?,?,NOW(),?)
            ON DUPLICATE KEY UPDATE maj_le = IF(valeur <=> VALUES(valeur), maj_le, VALUES(maj_le)),
                maj_par = IF(valeur <=> VALUES(valeur), maj_par, VALUES(maj_par)),
                valeur = VALUES(valeur), secret = VALUES(secret), indice = VALUES(indice), integration = VALUES(integration)')
            ->execute([$nom, $valeur, $sec ? 1 : 0, $sec ? cles_indice($valeur) : null, cles_portail($nom), cles_integration($nom),
                $par !== '' ? mb_substr($par, 0, 160) : null]);
    }
    try { $pdo->prepare('DELETE FROM crm_settings WHERE skey = ?')->execute([$nom]); } catch (Throwable $e) { /* pas de crm_settings ici */ }
    cles_toutes($pdo, true);
    return true;
}

/** La liste pour l'écran : nom, portail, intégration, indice, date, auteur — jamais la valeur d'un secret. */
function cles_liste(PDO $pdo): array
{
    cles_schema($pdo);
    $out = [];
    $toutes = cles_toutes($pdo);
    foreach ($pdo->query('SELECT cle, secret, indice, portail, integration, maj_le, maj_par FROM erp_cles ORDER BY portail, integration, cle')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if ((int) $r['secret'] !== 1) continue;
        $out[] = ['nom' => (string) $r['cle'], 'portail' => (string) $r['portail'], 'integration' => (string) ($r['integration'] ?? ''),
            'indice' => (string) ($r['indice'] ?? ''), 'le' => (string) $r['maj_le'], 'par' => (string) ($r['maj_par'] ?? ''),
            'lisible' => array_key_exists((string) $r['cle'], $toutes)];
    }
    return $out;
}

/** Le résumé pour un diagnostic : par portail, le nombre de secrets et d'identifiants, et les noms des clés communes —
 * jamais une valeur. Lu par tools/diag-schema.php (les outils passent par cet accesseur, jamais par une requête). */
function cles_resume(PDO $pdo): array
{
    cles_schema($pdo);
    $out = [];
    foreach ($pdo->query('SELECT cle, secret, portail FROM erp_cles ORDER BY portail, cle')->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $p = (string) $r['portail'];
        $out[$p] ??= ['secrets' => 0, 'identifiants' => 0, 'noms' => []];
        $out[$p][(int) $r['secret'] === 1 ? 'secrets' : 'identifiants']++;
        $out[$p]['noms'][] = (string) $r['cle'];
    }
    return $out;
}

function cles_table_existe(PDO $pdo, string $t): bool
{
    try {
        $st = $pdo->prepare("SELECT TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
        $st->execute([$t]);
        return (string) $st->fetchColumn() === 'BASE TABLE';
    } catch (Throwable $e) { return false; }
}

/** La reprise, faite par la première des trois applications qui lit une clé ; ensuite une marque sur le disque suffit. */
function cles_migrer_une_fois(PDO $pdo): void
{
    static $vu = false;
    if ($vu) return;
    $vu = true;
    $base = '';
    try { $base = (string) $pdo->query('SELECT DATABASE()')->fetchColumn(); } catch (Throwable $e) { }
    $marque = rtrim(sys_get_temp_dir(), '/') . '/atelierby-erp-cles-2026-11-' . preg_replace('/[^A-Za-z0-9_]/', '', $base) . '.ok';
    if (is_file($marque)) return;
    try {
        $b = cles_migrer($pdo);
        if (!empty($b['erreur'])) { error_log('erp_cles : ' . $b['erreur']); return; }
        @file_put_contents($marque, date('c'));
    } catch (Throwable $e) { error_log('erp_cles : ' . $e->getMessage()); }
}

/**
 * Reprise UNE fois (drapeau cles_erp_2026_11 de crm_settings) : crm_keys, les réglages partagés de crm_settings
 * et la connexion Meta de crm_meta_connexion passent dans erp_cles. Chaque valeur est relue avant d'effacer
 * l'original ; crm_keys n'est supprimée que si TOUTES ses lignes se relisent à l'identique (sinon gardée, dit).
 * crm_meta_connexion reste en place (Social et le Cockpit la lisent encore le temps de leur mise en ligne).
 */
function cles_migrer(PDO $pdo): array
{
    static $encours = false;   // cles_ecrire relit les clés, qui relancerait la reprise : une seule à la fois
    if ($encours) return ['deja' => true];
    $encours = true;
    try {
        return cles_migrer_faire($pdo);
    } finally {
        $encours = false;
    }
}

function cles_migrer_faire(PDO $pdo): array
{
    try {
        $f = $pdo->query("SELECT svalue FROM crm_settings WHERE skey = 'cles_erp_2026_11'")->fetchColumn();
        if ($f !== false && $f !== null && $f !== '') return ['deja' => true];
    } catch (Throwable $e) { return ['erreur' => 'crm_settings illisible']; }
    if ((int) $pdo->query("SELECT GET_LOCK('cles_erp_2026_11', 20)")->fetchColumn() !== 1) return ['erreur' => 'verrou'];
    try {
        $f = $pdo->query("SELECT svalue FROM crm_settings WHERE skey = 'cles_erp_2026_11'")->fetchColumn();
        if ($f !== false && $f !== null && $f !== '') return ['deja' => true];
        cles_schema($pdo);
        cles_toutes($pdo, true);
        $bilan = ['crm_keys' => [], 'reglages' => [], 'meta' => [], 'gardees' => [], 'illisibles' => []];
        $poser = function (string $nom, string $v, string $par) use ($pdo): bool {
            return cles_ecrire($pdo, $nom, $v, $par) && cles_lire($pdo, $nom) === $v;
        };
        // 1. crm_keys (5 nov.) → erp_cles
        if (cles_table_existe($pdo, 'crm_keys')) {
            $cols = $pdo->query('SHOW COLUMNS FROM crm_keys')->fetchAll(PDO::FETCH_COLUMN);
            $chiffre = in_array('ciphertext', $cols, true);
            $sel = 'SELECT name, value, updated_by' . ($chiffre ? ', ciphertext' : '') . ' FROM crm_keys';
            $tout = true;
            foreach ($pdo->query($sel)->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $nom = (string) $r['name'];
                $v = (string) ($r['value'] ?? '');
                if ($v === '' && $chiffre && (string) ($r['ciphertext'] ?? '') !== '') {
                    $v = (string) (cles_dechiffrer((string) $r['ciphertext'], $nom) ?? '');
                    if ($v === '') { $bilan['illisibles'][] = $nom; $tout = false; continue; }
                }
                if ($v === '' || !cles_est($nom)) continue;
                if ($poser($nom, $v, (string) ($r['updated_by'] ?? 'reprise'))) $bilan['crm_keys'][] = $nom;
                else { $bilan['gardees'][] = $nom; $tout = false; }
            }
            if ($tout) $pdo->exec('DROP TABLE crm_keys');
            else $bilan['gardees'][] = 'crm_keys (table gardée)';
        }
        // 2. Réglages partagés et secrets encore dans crm_settings
        $st = $pdo->prepare('SELECT svalue FROM crm_settings WHERE skey = ?');
        foreach (array_merge(array_keys(CLES_NOMS), array_keys(CLES_PARTAGEES)) as $nom) {
            $st->execute([$nom]);
            $v = $st->fetchColumn();
            if ($v === false || $v === null || trim((string) $v) === '') continue;
            if (cles_lire($pdo, $nom) !== null) { $bilan['gardees'][] = $nom . ' (déjà dans erp_cles, réglage gardé)'; continue; }
            if ($poser($nom, (string) $v, 'reprise')) $bilan['reglages'][] = $nom; else $bilan['gardees'][] = $nom;
        }
        // 3. Connexion Meta partagée (crm_meta_connexion) : ce que le CRM ne gardait pas dans ses réglages
        if (cles_table_existe($pdo, 'crm_meta_connexion')) {
            $map = ['system_token' => 'meta_system_token', 'system_token_type' => 'meta_system_token_type',
                'system_token_expire' => 'meta_system_token_expire', 'relais_social' => 'meta_relais_social',
                'relais_dernier' => 'meta_relais_dernier', 'graph_version' => 'meta_graph_version',
                'app_id' => 'meta_app_id', 'app_secret' => 'meta_app_secret', 'page_id' => 'meta_page_id',
                'page_token' => 'meta_page_token', 'verify_token' => 'meta_verify_token', 'webhook_url' => 'meta_callback_url'];
            foreach ($pdo->query('SELECT cle, valeur, par FROM crm_meta_connexion')->fetchAll(PDO::FETCH_ASSOC) as $r) {
                $nom = $map[(string) $r['cle']] ?? null;
                $v = trim((string) $r['valeur']);
                if ($nom === null || $v === '' || cles_lire($pdo, $nom) !== null) continue;
                if ($poser($nom, $v, (string) ($r['par'] ?? 'reprise'))) $bilan['meta'][] = $nom; else $bilan['gardees'][] = $nom;
            }
        }
        if ($bilan['illisibles']) error_log('erp_cles : lignes chiffrées de crm_keys illisibles (clé maîtresse ' . cles_fichier() . ') : ' . implode(', ', $bilan['illisibles']));
        $pdo->prepare("INSERT INTO crm_settings (skey, svalue) VALUES ('cles_erp_2026_11', ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)")
            ->execute([json_encode(['le' => date('Y-m-d H:i:s')] + $bilan, JSON_UNESCAPED_UNICODE)]);
        return $bilan;
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('cles_erp_2026_11')");
    }
}
