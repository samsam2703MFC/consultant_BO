<?php
/**
 * Sonde DeepL (lecture seule) — envoyé par SSH sur stdin par le workflow « DeepL — sonde de la clé ».
 *
 * La clé DeepL du client vit dans l'ERP (même serveur, /var/www/production) : son .env (DEEPL_API_KEY), sinon le
 * réglage chiffré n_app_secret « deepl_api_key » (AES-256-GCM, clé dérivée de PRODUCTION_JWT_SECRET, la règle de
 * MailboxSecretCipher de l'ERP). Ce script la LIT sur le serveur et demande à DeepL l'état du compte (/v2/usage).
 *
 * JAMAIS la clé, ni un morceau de la clé, n'est écrit : seulement d'où elle vient, le plan (Free / Pro) et le compteur
 * de caractères. Rien n'est écrit, ni dans l'ERP ni dans le CRM, et rien n'est traduit.
 */
declare(strict_types=1);

const ERP = '/var/www/production/app';

function lignes_env(string $fichier): array
{
    $auto = ERP . '/public/vendor/autoload.php';
    if (is_file($auto)) {
        require_once $auto;
        if (class_exists('Dotenv\\Dotenv')) return Dotenv\Dotenv::parse((string) file_get_contents($fichier));
    }
    $out = [];
    foreach (preg_split('/\R/', (string) file_get_contents($fichier)) as $l) {
        if (preg_match('/^\s*([A-Z0-9_]+)\s*=\s*(.*)$/', $l, $m)) $out[$m[1]] = trim($m[2], " \t\"'");
    }
    return $out;
}

function cle_deepl(): array
{
    $f = ERP . '/.env';
    if (!is_readable($f)) return ['', 'le fichier .env de l\'ERP est illisible pour ce compte'];
    $env = lignes_env($f);
    $k = trim((string) ($env['DEEPL_API_KEY'] ?? ''));
    if ($k !== '') return [$k, 'ERP, fichier .env (DEEPL_API_KEY)'];
    try {
        $dsn = 'mysql:host=' . ($env['DB_HOST'] ?? '127.0.0.1') . ';dbname=' . ($env['DB_NAME'] ?? '') . ';charset=utf8mb4'
            . (!empty($env['DB_PORT']) ? ';port=' . $env['DB_PORT'] : '');
        $pdo = new PDO($dsn, (string) ($env['DB_USER'] ?? ''), (string) ($env['DB_PASS'] ?? ''), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        $st = $pdo->prepare('SELECT secret FROM n_app_secret WHERE code = ? LIMIT 1');
        $st->execute(['deepl_api_key']);
        $payload = (string) ($st->fetchColumn() ?: '');
    } catch (Throwable $e) {
        return ['', 'base de l\'ERP illisible (' . get_class($e) . ')'];
    }
    if ($payload === '') return ['', 'aucune clé : ni DEEPL_API_KEY dans le .env de l\'ERP, ni réglage « deepl_api_key »'];
    $secret = trim((string) ($env['PRODUCTION_JWT_SECRET'] ?? ''));
    if (strlen($secret) < 16) return ['', 'réglage chiffré trouvé, mais PRODUCTION_JWT_SECRET manque pour le lire'];
    $p = explode(':', $payload, 4);
    if (count($p) !== 4 || $p[0] !== 'm1') return ['', 'réglage chiffré dans un format inconnu'];
    [, $iv, $tag, $c] = array_map(fn($x) => base64_decode($x, true), $p);
    $plain = openssl_decrypt((string) $c, 'aes-256-gcm', hash_hmac('sha256', 'n-user-mailbox-v1', $secret, true), OPENSSL_RAW_DATA, (string) $iv, (string) $tag);
    if ($plain === false || trim($plain) === '') {
        diag_dechiffrement($pdo, $env, $payload);
        return ['', 'réglage chiffré illisible avec le secret du serveur'];
    }
    return [trim($plain), 'ERP, réglage chiffré (Ustawienia › Stopki e-maili i tłumacz)'];
}

/** Pourquoi le réglage ne se lit pas — rien de secret n'est écrit : des longueurs, des nombres, des noms de fichiers. */
function diag_dechiffrement(PDO $pdo, array $env, string $payload): void
{
    $essai = function (string $sec, string $pl): bool {
        $p = explode(':', $pl, 4);
        if (count($p) !== 4 || $p[0] !== 'm1' || $sec === '') return false;
        [, $iv, $tag, $c] = array_map(fn($x) => base64_decode($x, true), $p);
        return openssl_decrypt((string) $c, 'aes-256-gcm', hash_hmac('sha256', 'n-user-mailbox-v1', $sec, true), OPENSSL_RAW_DATA, (string) $iv, (string) $tag) !== false;
    };
    $brut = '';
    foreach (preg_split('/\R/', (string) file_get_contents(ERP . '/.env')) as $l)
        if (preg_match('/^\s*PRODUCTION_JWT_SECRET\s*=\s*(.*)$/', $l, $m)) $brut = trim($m[1]);
    $sec = trim((string) ($env['PRODUCTION_JWT_SECRET'] ?? ''));
    echo "Diagnostic : Dotenv " . (class_exists('Dotenv\\Dotenv') ? 'oui' : 'non') . ', secret lu ' . strlen($sec) . ' car., ligne brute ' . strlen($brut) . " car.\n";
    $variantes = ['lu' => $sec, 'brut' => $brut, 'sans guillemets' => trim($brut, "\"' "), 'env du processus' => (string) (getenv('PRODUCTION_JWT_SECRET') ?: '')];
    try {
        $rows = $pdo->query("SELECT code, secret, updated_at FROM n_app_secret")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { $rows = []; }
    echo 'Réglages chiffrés dans n_app_secret : ' . count($rows) . "\n";
    foreach ($rows as $r) {
        $ok = [];
        foreach ($variantes as $n => $v) if ($essai($v, (string) $r['secret'])) $ok[] = $n;
        echo '  ' . $r['code'] . ' (' . $r['updated_at'] . ', ' . strlen((string) $r['secret']) . ' car.) : ' . ($ok ? 'lisible avec ' . implode(', ', $ok) : 'illisible') . "\n";
    }
    // Où d'autre le secret pourrait être posé (noms de fichiers seulement)
    $out = [];
    @exec('grep -rls PRODUCTION_JWT_SECRET /etc/php /etc/apache2 /etc/nginx /etc/systemd /etc/environment ' . escapeshellarg(ERP) . ' --include=*.conf --include=*.env --include=.env* --include=environment 2>/dev/null | head -20', $out);
    echo 'Fichiers qui nomment PRODUCTION_JWT_SECRET : ' . ($out ? implode(', ', $out) : 'aucun hors .env') . "\n";
    echo 'Base lue : ' . ($env['DB_NAME'] ?? '?') . "\n";
}

/** D'abord la table commune des clés du CRM (erp_cles) : toute ligne dont le nom parle de DeepL, valeur en clair. */
function cle_erp_cles(): array
{
    $api = getenv('CRM_API') ?: '/var/www/crm/public/api';
    if (!is_file($api . '/db.php')) return ['', 'CRM introuvable'];
    require_once $api . '/db.php';
    try {
        $rows = db()->query("SELECT cle, valeur, portail, maj_le FROM erp_cles WHERE LOWER(cle) LIKE '%deepl%'")->fetchAll(PDO::FETCH_ASSOC);
    } catch (Throwable $e) { return ['', 'erp_cles illisible (' . get_class($e) . ')']; }
    echo 'erp_cles : ' . count($rows) . " ligne(s) DeepL\n";
    foreach ($rows as $r) {
        $v = trim((string) $r['valeur']);
        $clair = $v !== '' && !preg_match('/^(m1|enc|v\d):/', $v);
        echo '  ' . $r['cle'] . ' (' . $r['portail'] . ', ' . $r['maj_le'] . ') : ' . ($v === '' ? 'vide' : ($clair ? 'en clair' : 'chiffrée')) . "\n";
        if ($clair) return [$v, 'erp_cles « ' . $r['cle'] . ' »'];
    }
    return ['', 'aucune clé DeepL en clair dans erp_cles'];
}

[$cle, $source] = cle_erp_cles();
if ($cle === '') { echo "erp_cles : {$source}\n"; [$cle, $source] = cle_deepl(); }
if ($cle === '') {
    echo "Clé DeepL : introuvable — {$source}\n";
    exit(1);
}
$free = str_ends_with($cle, ':fx');
$base = $free ? 'https://api-free.deepl.com' : 'https://api.deepl.com';
echo "Clé DeepL : trouvée — {$source}\n";
echo 'Plan : ' . ($free ? 'Free (api-free.deepl.com)' : 'Pro (api.deepl.com)') . "\n";

$ch = curl_init($base . '/v2/usage');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT => 20,
    CURLOPT_HTTPHEADER => ['Authorization: DeepL-Auth-Key ' . $cle, 'User-Agent: atelierby-crm/1.0'],
]);
$r = curl_exec($ch);
$code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);
unset($cle);
if ($code !== 200) {
    echo "DeepL répond HTTP {$code} : " . ($code === 403 ? 'clé refusée' : ($code === 456 ? 'quota épuisé' : 'erreur')) . "\n";
    exit(1);
}
$u = json_decode((string) $r, true) ?: [];
$n = (int) ($u['character_count'] ?? 0);
$max = (int) ($u['character_limit'] ?? 0);
printf("Caractères utilisés ce mois-ci : %s sur %s (reste %s)\n",
    number_format($n, 0, ',', '.'), $max ? number_format($max, 0, ',', '.') : 'sans limite', $max ? number_format(max(0, $max - $n), 0, ',', '.') : '—');
echo "Rien n'a été traduit ni écrit.\n";
