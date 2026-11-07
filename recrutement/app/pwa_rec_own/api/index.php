<?php
/**
 * L'Atelier By — Suivi recrutement (vue du propriétaire de la marque).
 *
 * API en LECTURE SEULE : un bilan agrégé du recrutement, rien d'opérationnel.
 * Aucune écriture en base, aucun envoi d'e-mail — ce module ne fait qu'observer.
 *
 *   POST /login    e-mail + mot de passe d'un compte consultant (crm_users)
 *   GET  /session  état de connexion
 *   POST /logout   déconnexion
 *   GET  /bilan    tous les indicateurs du moment
 *
 * Le front appelle ces routes en style PATH_INFO (./api/index.php/bilan) :
 * aucune règle de réécriture Apache n'est nécessaire.
 *
 * Connexion MySQL : SON config.local.php (posé une fois par le déploiement, copie de
 * celui du CRM — 7 nov. 2026 : chaque application a sa propre configuration). En
 * développement, à défaut, celui du dépôt du CRM.
 */

declare(strict_types=1);

// Production : jamais d'erreur PHP dans la réponse JSON — tout au log serveur.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

session_name('pwa_rec_own');
// Cookie durci : HttpOnly + SameSite=Lax + Secure en HTTPS (détection proxy
// incluse) — conditionnel pour ne pas casser le développement en http://.
$secureCookie = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $secureCookie, 'httponly' => true, 'samesite' => 'Lax']);
session_start();

header('Content-Type: application/json; charset=utf-8');

function out($d, int $c = 200): void
{
    http_response_code($c);
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
}

function cfg(): array
{
    $conf = ['db' => ['host' => '127.0.0.1', 'port' => '3306', 'name' => 'atelierby_db', 'user' => 'root', 'pass' => '', 'charset' => 'utf8mb4']];
    foreach ([
        __DIR__ . '/config.local.php',                          // la configuration de cette app (serveur : posée par le déploiement)
        __DIR__ . '/../../crm/api/config.local.php',            // arborescence du dépôt (dev local seulement)
    ] as $f) {
        if (is_file($f)) {
            $local = require $f;
            if (is_array($local)) { $conf = array_replace_recursive($conf, $local); break; }
        }
    }
    return $conf;
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = cfg()['db'];
        $pdo = new PDO(
            "mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=" . ($c['charset'] ?? 'utf8mb4'),
            $c['user'],
            $c['pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
        // Tables cd_* / fl_* regroupées sous crm_ (prefixe_crm.php, la même copie que les autres API).
        require_once __DIR__ . '/prefixe_crm.php';
        prefixe_crm_2026_10($pdo);
    }
    return $pdo;
}

function guard(): void
{
    if (empty($_SESSION['owner'])) out(['error' => 'unauthenticated'], 401);
}

function guard_admin(): void
{
    guard();
    if (($_SESSION['owner']['role'] ?? '') !== 'admin') out(['error' => 'forbidden'], 403);
}

/* Réglage partagé (crm_settings) — seule écriture de ce module : le hachage
   du token d'accès du propriétaire. Les données de recrutement, elles, ne
   sont jamais modifiées. */
function setting_get(string $k): ?string
{
    try {
        $st = db()->prepare('SELECT svalue FROM crm_settings WHERE skey = ?');
        $st->execute([$k]);
        $v = $st->fetchColumn();
        return $v === false ? null : (string) $v;
    } catch (Throwable $e) {
        return null;
    }
}

function setting_put(string $k, string $v): void
{
    db()->prepare('INSERT INTO crm_settings (skey, svalue) VALUES (?, ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)')->execute([$k, $v]);
}

/**
 * Dossier des bilans mensuels archivés — HORS racine web (jamais servi par
 * Apache, téléchargeable uniquement via l'API, survit aux déploiements).
 * Serveur : /var/www/pwa_rec_own/rapports · dépôt local : app/pwa_rec_own/rapports.
 */
function rapports_dir(): string
{
    $dir = basename(dirname(__DIR__)) === 'public'
        ? dirname(__DIR__, 2) . '/rapports'     // serveur : …/pwa_rec_own/public/api → …/pwa_rec_own/rapports
        : dirname(__DIR__) . '/rapports';       // arborescence du dépôt : …/pwa_rec_own/api → …/pwa_rec_own/rapports
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    return $dir;
}

const MOIS_FR = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
function mois_label(string $m): string
{
    [$y, $n] = array_map('intval', explode('-', $m));
    return (MOIS_FR[$n - 1] ?? $m) . ' ' . $y;
}

/** Chiffres d'un mois (AAAA-MM) — uniquement des horodatages fiables. */
function bilan_mois(PDO $pdo, string $m): array
{
    // Le mois en intervalle [début, début du mois suivant) : l'index sur created_at sert (DATE_FORMAT le rendait inutile).
    $debut = $m . '-01 00:00:00';
    $fin = date('Y-m-01 00:00:00', strtotime($m . '-01 +1 month'));
    $leads = ['count' => 0, 'byZone' => [], 'last' => []];
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM crm_fl_leads WHERE created_at >= ? AND created_at < ?");
        $st->execute([$debut, $fin]);
        $leads['count'] = (int) $st->fetchColumn();
        $st = $pdo->prepare("SELECT zone, COUNT(*) n FROM crm_fl_leads WHERE created_at >= ? AND created_at < ? GROUP BY zone ORDER BY n DESC");
        $st->execute([$debut, $fin]);
        foreach ($st->fetchAll() as $r) $leads['byZone'][] = ['label' => (string) $r['zone'], 'count' => (int) $r['n']];
        $st = $pdo->prepare("SELECT first_name, last_name, zone, created_at FROM crm_fl_leads WHERE created_at >= ? AND created_at < ? ORDER BY created_at DESC, id DESC LIMIT 8");
        $st->execute([$debut, $fin]);
        $leads['last'] = array_map(
            fn ($r) => ['name' => trim($r['first_name'] . ' ' . mb_substr((string) $r['last_name'], 0, 1) . '.'), 'zone' => $r['zone'], 'at' => $r['created_at']],
            $st->fetchAll()
        );
    } catch (Throwable $e) {
    }
    $newCands = 0;
    try {
        $st = $pdo->prepare("SELECT COUNT(*) FROM crm_candidates WHERE created_at >= ? AND created_at < ?");
        $st->execute([$debut, $fin]);
        $newCands = (int) $st->fetchColumn();
    } catch (Throwable $e) {
    }
    $mails = ['in' => 0, 'out' => 0];
    try {
        $st = $pdo->prepare("SELECT direction, COUNT(*) n FROM crm_messages WHERE created_at >= ? AND created_at < ? GROUP BY direction");
        $st->execute([$debut, $fin]);
        foreach ($st->fetchAll() as $r) $mails[$r['direction'] === 'entrant' ? 'in' : 'out'] = (int) $r['n'];
    } catch (Throwable $e) {
    }
    return ['month' => $m, 'label' => mois_label($m), 'leads' => $leads, 'newCandidates' => $newCands, 'mails' => $mails];
}

/** Rapport HTML autonome du mois (logo intégré, imprimable). */
function rapport_html(array $d): string
{
    $logo = @file_get_contents(__DIR__ . '/../img/logo.png');
    $logoTag = $logo !== false
        ? '<img src="data:image/png;base64,' . base64_encode($logo) . '" alt="L\'Atelier" style="height:34px">'
        : '<strong>L\'ATELIER</strong>';
    $esc = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
    $zones = '';
    foreach ($d['leads']['byZone'] as $z) {
        $zones .= '<tr><td>' . $esc($z['label']) . '</td><td style="text-align:right;font-weight:600">' . (int) $z['count'] . '</td></tr>';
    }
    if ($zones === '') $zones = '<tr><td colspan="2" style="color:#8A847C">Aucune demande ce mois-ci.</td></tr>';
    $last = '';
    foreach ($d['leads']['last'] as $l) {
        $last .= '<tr><td>' . $esc($l['name']) . '</td><td>' . $esc($l['zone']) . '</td><td style="text-align:right;color:#8A847C">' . $esc(substr((string) $l['at'], 0, 16)) . '</td></tr>';
    }
    if ($last === '') $last = '<tr><td colspan="3" style="color:#8A847C">—</td></tr>';
    $kpi = fn (string $lab, string $val) => '<td style="border:1px solid #E8E4DC;border-radius:10px;padding:12px 14px"><div style="font-size:11px;color:#8A847C">' . $lab . '</div><div style="font-size:24px;font-weight:600;color:#232220">' . $val . '</div></td>';
    return '<!doctype html><html lang="fr"><head><meta charset="utf-8"><title>Bilan recrutement — ' . $esc($d['label']) . '</title></head>'
        . '<body style="font-family:-apple-system,Segoe UI,Roboto,Arial,sans-serif;color:#232220;background:#fff;margin:0;padding:34px;max-width:720px">'
        . '<div style="display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:6px">' . $logoTag
        . '<span style="font-size:12px;color:#8A847C">généré le ' . date('d/m/Y à H:i') . '</span></div>'
        . '<h1 style="font-size:22px;font-weight:600;margin:14px 0 2px">Bilan recrutement — ' . $esc($d['label']) . '</h1>'
        . '<p style="font-size:12.5px;color:#8A847C;margin:0 0 20px">Document archivé par le Suivi recrutement (lecture seule, données de la base au moment de la génération).</p>'
        . '<table style="border-collapse:separate;border-spacing:10px 0;margin:0 -10px 20px"><tr>'
        . $kpi('Nouvelles demandes', (string) $d['leads']['count'])
        . $kpi('Nouveaux candidats CRM', (string) $d['newCandidates'])
        . $kpi('E-mails reçus / envoyés', $d['mails']['in'] . ' / ' . $d['mails']['out'])
        . '</tr></table>'
        . '<h2 style="font-size:14px;margin:18px 0 8px">Demandes par emplacement</h2>'
        . '<table style="width:100%;border-collapse:collapse;font-size:13px">' . $zones . '</table>'
        . '<h2 style="font-size:14px;margin:22px 0 8px">Dernières demandes du mois</h2>'
        . '<table style="width:100%;border-collapse:collapse;font-size:13px">' . $last . '</table>'
        . '<p style="font-size:11px;color:#B8B2A8;margin-top:26px">L\'Atelier By — suivi recrutement franchise.</p>'
        . '</body></html>';
}

/* ---- routage (PATH_INFO, sans réécriture serveur) ---- */
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$script = $_SERVER['SCRIPT_NAME'] ?? '';
if ($script !== '' && str_starts_with($path, $script)) {
    $path = substr($path, strlen($script));            // /…/index.php/bilan → /bilan
} else {
    $base = rtrim(dirname($script), '/');
    if ($base !== '' && str_starts_with($path, $base)) $path = substr($path, strlen($base));
}
$path = '/' . ltrim($path, '/');

try {
    if ($method === 'POST' && $path === '/login') {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        $email = strtolower(trim((string) ($b['email'] ?? '')));
        $pass = (string) ($b['password'] ?? '');
        if ($email === '' || $pass === '') out(['error' => 'invalid'], 422);
        // Même règle que le CRM : un compte désactivé ne se connecte plus.
        $st = db()->prepare('SELECT name, email, role, password_hash, active FROM crm_users WHERE LOWER(email) = ? LIMIT 1');
        $st->execute([$email]);
        $u = $st->fetch();
        if (!$u || !password_verify($pass, (string) $u['password_hash']) || !(int) ($u['active'] ?? 1)) out(['error' => 'bad_credentials'], 401);
        session_regenerate_id(true);                     // anti-fixation de session
        $_SESSION['owner'] = ['name' => $u['name'], 'email' => $u['email'], 'role' => $u['role']];
        out(['ok' => true, 'user' => $_SESSION['owner']]);
    }

    // ---- Accès du propriétaire par lien avec token (page à part, sans mot de passe) ----
    if ($method === 'POST' && $path === '/token-login') {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        $t = (string) ($b['token'] ?? '');
        $hash = setting_get('owner_token_hash');
        if (!preg_match('/^[a-f0-9]{32,64}$/', $t) || $hash === null || $hash === ''
            || !hash_equals($hash, hash('sha256', $t))) {
            usleep(350000);                              // freine la force brute
            out(['error' => 'bad_token'], 401);
        }
        session_regenerate_id(true);                     // anti-fixation de session
        $_SESSION['owner'] = ['name' => 'Propriétaire', 'email' => '', 'role' => 'owner'];
        out(['ok' => true, 'user' => $_SESSION['owner']]);
    }
    // Gestion du lien (admins uniquement) : le token n'est montré qu'à la création.
    if ($method === 'GET' && $path === '/owner-link') {
        guard_admin();
        $h = setting_get('owner_token_hash');
        out(['exists' => $h !== null && $h !== '']);
    }
    if ($method === 'POST' && $path === '/owner-link') {
        guard_admin();
        $token = bin2hex(random_bytes(16));
        setting_put('owner_token_hash', hash('sha256', $token));
        out(['ok' => true, 'token' => $token]);
    }
    if ($method === 'DELETE' && $path === '/owner-link') {
        guard_admin();
        setting_put('owner_token_hash', '');
        out(['ok' => true]);
    }

    if ($method === 'GET' && $path === '/session') {
        out(['authenticated' => !empty($_SESSION['owner']), 'user' => $_SESSION['owner'] ?? null]);
    }

    if ($method === 'POST' && $path === '/logout') {
        $_SESSION = [];
        session_destroy();
        out(['ok' => true]);
    }

    // ---- Bilan mensuel : chiffres du mois + archivage dans le dossier dédié ----
    if ($method === 'GET' && $path === '/mois') {
        guard();
        $m = (string) ($_GET['m'] ?? date('Y-m'));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m)) out(['error' => 'bad_month'], 422);
        out(bilan_mois(db(), $m));
    }
    if ($method === 'POST' && $path === '/rapport') {
        guard();
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        $m = (string) (($b['m'] ?? null) ?: date('Y-m'));
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $m)) out(['error' => 'bad_month'], 422);
        $html = rapport_html(bilan_mois(db(), $m));
        $file = "bilan-{$m}.html";
        if (@file_put_contents(rapports_dir() . '/' . $file, $html) === false) {
            out(['error' => 'write_failed', 'message' => 'Dossier des bilans non inscriptible sur le serveur.'], 500);
        }
        out(['ok' => true, 'file' => $file, 'label' => mois_label($m)]);
    }
    if ($method === 'GET' && $path === '/rapports') {
        guard();
        $list = [];
        foreach (glob(rapports_dir() . '/bilan-*.html') ?: [] as $f) {
            $base = basename($f);
            if (preg_match('/^bilan-(\d{4}-\d{2})\.html$/', $base, $mm)) {
                $list[] = ['file' => $base, 'month' => $mm[1], 'label' => mois_label($mm[1]), 'at' => date('Y-m-d H:i', (int) filemtime($f))];
            }
        }
        usort($list, fn ($a, $b) => strcmp($b['month'], $a['month']));
        out(['rapports' => $list]);
    }
    if ($method === 'GET' && $path === '/rapport') {
        guard();
        $f = (string) ($_GET['f'] ?? '');
        // nom strictement contrôlé — aucune traversée de chemin possible
        if (!preg_match('/^bilan-\d{4}-\d{2}\.html$/', $f)) out(['error' => 'not_found'], 404);
        $full = rapports_dir() . '/' . $f;
        if (!is_file($full)) out(['error' => 'not_found'], 404);
        header('Content-Type: text/html; charset=utf-8');
        header('Content-Disposition: inline; filename="' . $f . '"');
        readfile($full);
        exit;
    }

    if ($method === 'GET' && $path === '/bilan') {
        guard();
        $pdo = db();
        $isSuccess = fn (?string $r): bool => $r !== null && preg_match('/abouti|ouverte/i', $r) === 1;

        // Étapes du pipeline (ordre du CRM) + candidats.
        $stages = $pdo->query('SELECT name FROM crm_stages ORDER BY position')->fetchAll(PDO::FETCH_COLUMN);
        $cands = $pdo->query('SELECT zone, stage_idx, waiting, closed, closure_reason FROM crm_candidates')->fetchAll();

        $total = count($cands);
        $active = $signed = $dropped = $waiting = 0;
        $byStageActive = array_fill(0, max(1, count($stages)), 0);
        $byStageClosed = array_fill(0, max(1, count($stages)), 0);
        $byZone = [];
        $byReason = [];
        foreach ($cands as $c) {
            $i = min((int) $c['stage_idx'], count($stages) - 1);
            $z = trim((string) $c['zone']) !== '' ? (string) $c['zone'] : '—';
            $byZone[$z] = ($byZone[$z] ?? 0) + 1;
            if ((int) $c['closed'] === 1) {
                $byStageClosed[$i]++;
                if ($isSuccess($c['closure_reason'])) $signed++;
                else {
                    $dropped++;
                    $r = trim((string) ($c['closure_reason'] ?? '')) ?: 'Non précisé';
                    $byReason[$r] = ($byReason[$r] ?? 0) + 1;
                }
            } else {
                $active++;
                $byStageActive[$i]++;
                if ((int) $c['waiting'] === 1) $waiting++;
            }
        }
        arsort($byZone);
        arsort($byReason);

        // Demandes du formulaire franchise (crm_fl_leads).
        $leads = ['d7' => 0, 'd30' => 0, 'total' => 0, 'last' => []];
        try {
            $leads['d7'] = (int) $pdo->query('SELECT COUNT(*) FROM crm_fl_leads WHERE created_at >= NOW() - INTERVAL 7 DAY')->fetchColumn();
            $leads['d30'] = (int) $pdo->query('SELECT COUNT(*) FROM crm_fl_leads WHERE created_at >= NOW() - INTERVAL 30 DAY')->fetchColumn();
            $leads['total'] = (int) $pdo->query('SELECT COUNT(*) FROM crm_fl_leads')->fetchColumn();
            $leads['last'] = array_map(
                fn ($r) => ['name' => trim($r['first_name'] . ' ' . mb_substr((string) $r['last_name'], 0, 1) . '.'), 'zone' => $r['zone'], 'at' => $r['created_at']],
                $pdo->query('SELECT first_name, last_name, zone, created_at FROM crm_fl_leads ORDER BY created_at DESC, id DESC LIMIT 5')->fetchAll()
            );
        } catch (Throwable $e) {
            // table absente : le bloc « demandes » restera à zéro
        }

        // Espace candidat : comptes ouverts + badges gagnés.
        $portal = ['accounts' => 0, 'badges' => 0];
        try {
            $portal['accounts'] = (int) $pdo->query('SELECT COUNT(*) FROM crm_cd_candidates')->fetchColumn();
            $portal['badges'] = (int) $pdo->query('SELECT COUNT(*) FROM crm_cd_candidate_badges')->fetchColumn();
        } catch (Throwable $e) {
        }

        // Coûts de recrutement (crm_settings) + campagnes publicitaires.
        $setting = function (string $k) use ($pdo): ?string {
            $st = $pdo->prepare('SELECT svalue FROM crm_settings WHERE skey = ?');
            $st->execute([$k]);
            $v = $st->fetchColumn();
            return $v === false ? null : (string) $v;
        };
        $fixed = (float) ($setting('cost_fixed') ?: 0);
        $signP = (float) ($setting('cost_signature') ?: 0);
        $ads = (float) ($setting('cost_ads') ?: 0);
        $fairs = (float) ($setting('cost_fairs') ?: 0);
        $camps = json_decode($setting('ad_campaigns') ?: '[]', true);
        $camps = is_array($camps) ? array_values(array_filter($camps, fn ($c) => is_array($c) && trim((string) ($c['name'] ?? '')) !== '')) : [];
        $campsTotal = array_sum(array_map(fn ($c) => max(0, (float) ($c['amount'] ?? 0)), $camps));
        $grand = $fixed + $signP * $signed + $ads + $fairs + $campsTotal;

        out([
            'generatedAt' => date('c'),
            'totals' => [
                'candidates' => $total, 'active' => $active, 'waiting' => $waiting,
                'signed' => $signed, 'dropped' => $dropped,
                'conversion' => $total > 0 ? (int) round($signed / $total * 100) : 0,
            ],
            'stages' => array_map(
                fn ($name, $i) => ['name' => $name, 'active' => $byStageActive[$i] ?? 0, 'closed' => $byStageClosed[$i] ?? 0],
                $stages,
                array_keys($stages)
            ),
            'zones' => array_map(fn ($k, $v) => ['label' => $k, 'count' => $v], array_keys($byZone), array_values($byZone)),
            'reasons' => array_map(fn ($k, $v) => ['label' => $k, 'count' => $v], array_keys($byReason), array_values($byReason)),
            'leads' => $leads,
            'portal' => $portal,
            'costs' => [
                'fixed' => $fixed, 'signaturePrime' => $signP, 'ads' => $ads, 'fairs' => $fairs,
                'campaigns' => array_map(fn ($c) => [
                    'name' => (string) $c['name'],
                    'provider' => (string) ($c['provider'] ?? ''),
                    'amount' => max(0, (float) ($c['amount'] ?? 0)),
                ], $camps),
                'campaignsTotal' => $campsTotal,
                'grandTotal' => $grand,
                'perCandidate' => $total > 0 ? $grand / $total : null,
                'perSignature' => $signed > 0 ? $grand / $signed : null,
            ],
        ]);
    }

    out(['error' => 'not_found'], 404);
} catch (Throwable $e) {
    error_log('pwa_rec_own api: ' . $e->getMessage());
    out(['error' => 'server_error'], 500);
}
