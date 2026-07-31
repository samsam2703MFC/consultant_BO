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
 * Connexion MySQL : config.local.php local s'il existe, sinon celui du CRM
 * sur le même serveur — rien à configurer au déploiement.
 */

declare(strict_types=1);

session_name('pwa_rec_own');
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
        __DIR__ . '/config.local.php',                          // réglage propre à cette app (optionnel)
        __DIR__ . '/../../../crm/public/api/config.local.php',  // serveur : /var/www/crm/public/api
        __DIR__ . '/../../crm/api/config.local.php',            // arborescence du dépôt (dev local)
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
    }
    return $pdo;
}

function guard(): void
{
    if (empty($_SESSION['owner'])) out(['error' => 'unauthenticated'], 401);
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
        $st = db()->prepare('SELECT name, email, role, password_hash FROM crm_users WHERE LOWER(email) = ? LIMIT 1');
        $st->execute([$email]);
        $u = $st->fetch();
        if (!$u || !password_verify($pass, (string) $u['password_hash'])) out(['error' => 'bad_credentials'], 401);
        $_SESSION['owner'] = ['name' => $u['name'], 'email' => $u['email'], 'role' => $u['role']];
        out(['ok' => true, 'user' => $_SESSION['owner']]);
    }

    if ($method === 'GET' && $path === '/session') {
        out(['authenticated' => !empty($_SESSION['owner']), 'user' => $_SESSION['owner'] ?? null]);
    }

    if ($method === 'POST' && $path === '/logout') {
        $_SESSION = [];
        session_destroy();
        out(['ok' => true]);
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

        // Demandes du formulaire franchise (fl_leads).
        $leads = ['d7' => 0, 'd30' => 0, 'total' => 0, 'last' => []];
        try {
            $leads['d7'] = (int) $pdo->query('SELECT COUNT(*) FROM fl_leads WHERE created_at >= NOW() - INTERVAL 7 DAY')->fetchColumn();
            $leads['d30'] = (int) $pdo->query('SELECT COUNT(*) FROM fl_leads WHERE created_at >= NOW() - INTERVAL 30 DAY')->fetchColumn();
            $leads['total'] = (int) $pdo->query('SELECT COUNT(*) FROM fl_leads')->fetchColumn();
            $leads['last'] = array_map(
                fn ($r) => ['name' => trim($r['first_name'] . ' ' . mb_substr((string) $r['last_name'], 0, 1) . '.'), 'zone' => $r['zone'], 'at' => $r['created_at']],
                $pdo->query('SELECT first_name, last_name, zone, created_at FROM fl_leads ORDER BY created_at DESC, id DESC LIMIT 5')->fetchAll()
            );
        } catch (Throwable $e) {
            // table absente : le bloc « demandes » restera à zéro
        }

        // Espace candidat : comptes ouverts + badges gagnés.
        $portal = ['accounts' => 0, 'badges' => 0];
        try {
            $portal['accounts'] = (int) $pdo->query('SELECT COUNT(*) FROM cd_candidates')->fetchColumn();
            $portal['badges'] = (int) $pdo->query('SELECT COUNT(*) FROM cd_candidate_badges')->fetchColumn();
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
    out(['error' => 'server_error', 'message' => $e->getMessage()], 500);
}
