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
    if ($plain === false || trim($plain) === '') return ['', 'réglage chiffré illisible avec le secret du serveur'];
    return [trim($plain), 'ERP, réglage chiffré (Ustawienia › Stopki e-maili i tłumacz)'];
}

[$cle, $source] = cle_deepl();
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
