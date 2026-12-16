<?php
/**
 * TF Buddy (panel atelierby.tfbuddy.com) — LECTURE SEULE, aucun identifiant affiché.
 *
 * Le CRM se branche sur le compte consultant du BO consultant (Cockpit) : réglage
 * `panelApi` de `ceo_app_setting` (base partagée), sinon `panelApi` de
 * /var/www/consulant_bo/config/config.php, sinon PANEL_API_*. On dit d'où vient
 * chaque valeur, on se connecte (POST /consultant/auth/login, comme le BO) et on
 * lit les RÉFÉRENTIELS de formation (compétences, formations, parcours, cours) :
 * code HTTP, nombre, champs, et les libellés — jamais de donnée d'employé.
 */
function est_liste($a): bool { return is_array($a) && ($a === [] || array_keys($a) === range(0, count($a) - 1)); }

$api = rtrim(getenv('CRM_API_DIR') ?: '/var/www/crm/public/api', '/');
$cfg = @include "$api/config.local.php";
if (!is_array($cfg) || empty($cfg['db'])) { echo "  config.local.php illisible.\n"; exit; }
$d = $cfg['db'];
try {
    $pdo = new PDO("mysql:host={$d['host']};port={$d['port']};dbname={$d['name']};charset=utf8mb4", $d['user'], $d['pass'], [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (Throwable $e) { echo '  connexion MySQL KO : ' . $e->getMessage() . "\n"; exit; }

$reglage = [];
try {
    require_once "$api/lib/cles.php";   // l'accesseur des clés : jamais de requête directe sur la table
    $e = [];
    foreach (['tfbuddy_base', 'tfbuddy_phone', 'tfbuddy_password'] as $k) $e[$k] = (string) cles_lire($pdo, $k);
    echo '  erp_cles (lu par le CRM depuis le 7 nov. 2026) : ' . implode(', ', array_map(fn ($k) => $k . (trim($e[$k]) !== '' ? ' présent' : ' absent ou vide'), array_keys($e))) . "
";
    if (!empty($e['tfbuddy_phone'])) $reglage = ['base' => $e['tfbuddy_base'] ?? '', 'phone' => $e['tfbuddy_phone'], 'password' => $e['tfbuddy_password'] ?? ''];
} catch (Throwable $e2) { echo '  erp_cles illisible : ' . $e2->getMessage() . "
"; }
if (!$reglage) try {
    $v = $pdo->query("SELECT value FROM ceo_app_setting WHERE `key` = 'panelApi'")->fetchColumn();
    $reglage = is_string($v) ? (json_decode($v, true) ?: []) : [];
    echo '  Réglage panelApi du BO (ceo_app_setting) : ' . ($v === false ? 'absent' : 'présent') . "\n";
} catch (Throwable $e) { echo '  ceo_app_setting illisible : ' . $e->getMessage() . "\n"; }
$boCfg = '/var/www/consulant_bo/config/config.php';
$bo = is_file($boCfg) ? @include $boCfg : null;
$fichier = is_array($bo) && is_array($bo['panelApi'] ?? null) ? $bo['panelApi'] : [];
echo '  config.php du BO : ' . (is_file($boCfg) ? (is_array($bo) ? ('lisible, panelApi ' . ($fichier ? 'présent' : 'absent')) : 'illisible') : 'absent') . "\n";

$val = function (string $k, string $env, string $def = '') use ($reglage, $fichier): array {
    foreach (['réglage du BO' => $reglage[$k] ?? null, 'config.php du BO' => $fichier[$k] ?? null] as $src => $v) {
        if (is_string($v) && trim($v) !== '') { return [trim($v), $src]; }
    }
    $e = (string) (getenv($env) ?: '');
    return $e !== '' ? [$e, 'environnement'] : [$def, $def !== '' ? 'défaut' : 'absent'];
};
[$base, $sb] = $val('base', 'PANEL_API_BASE', 'https://atelierby.tfbuddy.com/api/v1');
[$tel, $st] = $val('phone', 'PANEL_API_PHONE');
[$mdp, $sm] = $val('password', 'PANEL_API_PASSWORD');
$base = rtrim($base, '/');
echo "  Adresse : $base ($sb)\n";
echo '  Téléphone du compte : ' . ($tel !== '' ? 'défini (' . strlen(preg_replace('/\D/', '', $tel)) . " chiffres, $st)" : 'ABSENT') . "\n";
echo '  Mot de passe : ' . ($mdp !== '' ? "défini ($sm)" : 'ABSENT') . "\n";
if ($tel === '' || $mdp === '') { echo "  → pas d'identifiants : connexion impossible.\n"; exit; }

$http = function (string $method, string $url, ?array $body = null, ?string $tok = null): array {
    $ch = curl_init($url);
    $h = ['Accept: application/json'];
    if ($body !== null) { $h[] = 'Content-Type: application/json'; }
    if ($tok !== null) { $h[] = 'Authorization: Bearer ' . $tok; }
    curl_setopt_array($ch, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => 25, CURLOPT_CONNECTTIMEOUT => 6]);
    if ($body !== null) { curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body)); }
    $t0 = microtime(true);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    return [$code, $raw === false ? null : json_decode((string) $raw, true), $raw === false ? $err : '', round(microtime(true) - $t0, 1), $raw === false ? 0 : strlen((string) $raw)];
};

[$code, $res, $err, $s] = $http('POST', "$base/consultant/auth/login", ['phone' => $tel, 'password' => $mdp]);
$tok = null;
foreach ([$res['access_token'] ?? null, $res['token'] ?? null, $res['data']['access_token'] ?? null, $res['data']['token'] ?? null] as $c) {
    if (is_string($c) && $c !== '') { $tok = $c; break; }
}
echo "  Connexion consultant : HTTP $code en {$s} s" . ($err ? " — $err" : '') . ($tok ? ' — jeton reçu' : ' — PAS de jeton' . (isset($res['description']) ? ' : ' . $res['description'] : '')) . "\n";
if (!$tok) { exit; }
$p = explode('.', $tok);
$claims = isset($p[1]) ? json_decode((string) base64_decode(strtr($p[1], '-_', '+/')), true) : null;
if (is_array($claims)) {
    $vis = [];
    foreach ($claims as $k => $v) { $vis[] = in_array($k, ['role', 'roles', 'type', 'scope', 'scopes', 'user_type', 'kind', 'exp', 'iat'], true) ? $k . '=' . (is_scalar($v) ? (string) $v : json_encode($v)) : $k; }
    echo '  Jeton (champs) : ' . implode(', ', $vis) . "\n";
}

/** Champs lisibles d'un élément : identifiant, code, libellés, durées — rien d'autre. */
$resume = function ($x): string {
    if (!is_array($x)) { return json_encode($x, JSON_UNESCAPED_UNICODE); }
    $out = [];
    foreach ($x as $k => $v) {
        if (!is_scalar($v) || $v === '' ) { continue; }
        if (preg_match('/^(id|code|number|no|lp|position|order|sort|lang|lang_code|level|section|section_id|category|category_id|subcategory_id|group_id|subgroup_id|career_path_id|type)$/i', (string) $k)
            || preg_match('/name|title|label|nazwa|tytul|hour|duration|minute|time|days|czas|godz/i', (string) $k)) {
            $s = (string) $v;
            $out[] = $k . '=' . (mb_strlen($s) > 70 ? mb_substr($s, 0, 70) . '…' : $s);
        } elseif (preg_match('/desc|opis/i', (string) $k)) {
            $out[] = $k . '=(' . mb_strlen((string) $v) . ' car.)';
        }
    }
    return implode(' · ', $out);
};
$liste = function ($r): ?array {
    if (!is_array($r)) { return null; }
    $r = $r['data'] ?? $r;
    if (is_array($r) && isset($r['items']) && is_array($r['items'])) { return $r['items']; }
    if (is_array($r) && est_liste($r)) { return $r; }
    return null;
};

$chemins = ['/competencies', '/competencies?lang_code=fr', '/operational-framework/trainings', '/career-paths', '/career-stages',
    '/courses', '/course-sets', '/course-groups', '/course-subgroups', '/course-commission/courses', '/product-competences'];
$premiers = [];
foreach ($chemins as $c) {
    [$code, $res, $err, $s, $taille] = $http('GET', $base . $c, null, $tok);
    $l = $liste($res);
    echo "\n  GET $c → HTTP $code en {$s} s, " . round($taille / 1024, 1) . ' Ko' . ($err ? " — $err" : '');
    if ($code < 200 || $code >= 300) {
        $m = is_array($res) ? ($res['description'] ?? $res['message'] ?? $res['error'] ?? '') : '';
        echo ($m ? ' — ' . (is_string($m) ? $m : json_encode($m)) : '') . "\n";
        continue;
    }
    if ($l === null) { echo ' — objet : ' . implode(', ', array_keys(is_array($res) ? $res : [])) . "\n"; continue; }
    echo ' — ' . count($l) . " éléments\n";
    if ($l) {
        echo '    champs : ' . implode(', ', array_map(fn ($k, $v) => $k . (is_array($v) ? '[' . (est_liste($v) ? count($v) : 'obj') . ']' : ''), array_keys((array) $l[0]), (array) $l[0])) . "\n";
        $premiers[$c] = $l[0];
    }
    $max = $c === '/product-competences' ? 8 : 120;
    foreach (array_slice($l, 0, $max) as $x) { echo '    · ' . $resume($x) . "\n"; }
    if (count($l) > $max) { echo '    … ' . (count($l) - $max) . " de plus\n"; }
}

// Le détail d'UN élément de chaque référentiel (sous-listes : compétences d'un parcours, d'une formation…).
foreach (['/career-paths' => '/career-paths/%d/stages', '/career-stages' => '/career-stages/%d/competencies', '/operational-framework/trainings' => '/operational-framework/trainings/%d', '/course-sets' => '/course-set/%d/courses'] as $src => $tpl) {
    if (empty($premiers[$src]['id'])) { continue; }
    $c = sprintf($tpl, (int) $premiers[$src]['id']);
    [$code, $res, $err, $s] = $http('GET', $base . $c, null, $tok);
    $l = $liste($res);
    echo "\n  GET $c → HTTP $code en {$s} s" . ($l !== null ? ', ' . count($l) . ' éléments' : '') . "\n";
    if ($l) { foreach (array_slice($l, 0, 25) as $x) { echo '    · ' . $resume($x) . "\n"; } }
    elseif (is_array($res)) { echo '    ' . $resume($res['data'] ?? $res) . "\n    clés : " . implode(', ', array_keys((array) ($res['data'] ?? $res))) . "\n"; }
}
