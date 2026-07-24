<?php
/**
 * CRM Suivi Candidat — persistence API.
 *   GET  /state   -> full CRM state (stages+docs, candidates+notes+docs, zones)
 *   PUT  /state   -> replace the whole state transactionally (body = same shape)
 *
 * The React app loads /state on mount and saves (debounced) after each change,
 * so candidates, stages, annotations and documents persist in `crm_*` tables.
 */
declare(strict_types=1);

require __DIR__ . '/db.php';
$config = require __DIR__ . '/config.php';

// Dedicated session name so the consultant login never collides with the
// candidate portal session on a shared domain.
session_name('crm_sid');
session_start();

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = array_map('trim', explode(',', (string) ($config['cors_origins'] ?? '')));
if ($origin && in_array($origin, $allowed, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Allow-Methods: GET, PUT, POST, OPTIONS');
}
header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') { http_response_code(204); exit; }

function out($d, int $c = 200): void { http_response_code($c); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }

/** Fetch a consultant account by e-mail (any state), or null. */
function crm_find_user(string $email): ?array
{
    $st = db()->prepare('SELECT id, email, password_hash, name, role, active FROM crm_users WHERE email = ? LIMIT 1');
    $st->execute([$email]);
    $u = $st->fetch();
    return $u ?: null;
}

/** The active account for the current session, or null (re-checks `active`). */
function crm_current_user(): ?array
{
    if (empty($_SESSION['crm_user_id'])) return null;
    $st = db()->prepare('SELECT id, email, name, role FROM crm_users WHERE id = ? AND active = 1 LIMIT 1');
    $st->execute([(int) $_SESSION['crm_user_id']]);
    $u = $st->fetch();
    return $u ?: null;
}

/** Append a row to the access journal. Best-effort — never breaks the request. */
function crm_log(?int $userId, string $email, string $event): void
{
    try {
        $st = db()->prepare('INSERT INTO crm_login_log (user_id, email, event, ip, user_agent) VALUES (?,?,?,?,?)');
        $st->execute([
            $userId,
            mb_substr($email, 0, 190),
            $event,
            $_SERVER['REMOTE_ADDR'] ?? null,
            mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255),
        ]);
    } catch (Throwable $e) { /* logging must not block auth */ }
}

function crm_authenticated(): bool { return !empty($_SESSION['crm_auth']); }

/** Stop the request with 401 unless a still-active consultant is signed in. */
function require_crm_auth(): void
{
    if (!crm_authenticated() || !crm_current_user()) out(['error' => 'unauthenticated'], 401);
}

/* ---- emplacements / opportunités (cd_opportunities) ---- */
function opp_row(array $r): array
{
    return [
        'id'         => (int) $r['id'],
        'position'   => (int) $r['position'],
        'city'       => $r['city'],
        'spot'       => $r['spot'],
        'surface'    => $r['surface'],
        'revenue'    => $r['revenue'],
        'investment' => $r['investment'],
        'completion' => $r['completion'],
        'status'     => $r['status'],
        'kind'       => $r['kind'],
        'photo'      => $r['photo'],
        'archived'   => (int) $r['archived'],
    ];
}

/** All opportunities (active AND archived) for the CRM manager. */
function opps_all(): array
{
    $rows = db()->query('SELECT * FROM cd_opportunities ORDER BY archived, position, id')->fetchAll();
    return array_map('opp_row', $rows);
}

/** Insert (id null) or update an opportunity; returns its id. */
function opp_save(?int $id, array $b): int
{
    $kinds = ['avail', 'signed', 'works', 'prospect'];
    $f = [
        'position'   => (int) ($b['position'] ?? 0),
        'city'       => mb_substr(trim((string) ($b['city'] ?? '')), 0, 80),
        'spot'       => mb_substr(trim((string) ($b['spot'] ?? '')), 0, 120),
        'surface'    => mb_substr(trim((string) ($b['surface'] ?? '')), 0, 20),
        'revenue'    => mb_substr(trim((string) ($b['revenue'] ?? '')), 0, 20),
        'investment' => mb_substr(trim((string) ($b['investment'] ?? '')), 0, 20),
        'completion' => mb_substr(trim((string) ($b['completion'] ?? '')), 0, 20),
        'status'     => mb_substr(trim((string) ($b['status'] ?? '')), 0, 40),
        'kind'       => in_array($b['kind'] ?? '', $kinds, true) ? $b['kind'] : 'prospect',
        'archived'   => !empty($b['archived']) ? 1 : 0,
    ];
    if ($id === null) {
        $cols = implode(',', array_keys($f));
        $ph = implode(',', array_fill(0, count($f), '?'));
        db()->prepare("INSERT INTO cd_opportunities ($cols) VALUES ($ph)")->execute(array_values($f));
        return (int) db()->lastInsertId();
    }
    $set = implode(', ', array_map(fn ($k) => "$k = ?", array_keys($f)));
    db()->prepare("UPDATE cd_opportunities SET $set WHERE id = ?")->execute([...array_values($f), $id]);
    return $id;
}

/** Store an uploaded photo under crm/public/uploads and save its web path. */
function opp_photo(int $id): array
{
    if (empty($_FILES['photo']) || ($_FILES['photo']['error'] ?? 1) !== UPLOAD_ERR_OK) {
        out(['error' => 'no_file'], 422);
    }
    $f = $_FILES['photo'];
    $ext = strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) out(['error' => 'bad_type'], 422);
    if ((int) $f['size'] > 5 * 1024 * 1024) out(['error' => 'too_large'], 422);
    $dir = __DIR__ . '/../uploads/opportunities';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) out(['error' => 'mkdir_failed'], 500);
    $name = $id . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], "$dir/$name")) out(['error' => 'save_failed'], 500);
    $web = '/crm/uploads/opportunities/' . $name;
    db()->prepare('UPDATE cd_opportunities SET photo = ? WHERE id = ?')->execute([$web, $id]);
    return ['ok' => true, 'photo' => $web];
}

/* ---- documents : Lexique (types) + modèles (publipostage) + documents générés ---- */

/** All document types (the Lexique taxonomy). */
function doc_types_all(): array
{
    return db()->query('SELECT id, type_key, label, position FROM crm_doc_types ORDER BY position, id')->fetchAll();
}

/** Create or rename a document type; returns its id. */
function doc_type_save(array $b): int
{
    $key = mb_substr(trim((string) ($b['key'] ?? '')), 0, 40);
    $label = mb_substr(trim((string) ($b['label'] ?? '')), 0, 120);
    if ($key === '' || $label === '') out(['error' => 'bad_body'], 422);
    $pos = (int) db()->query('SELECT COALESCE(MAX(position),0)+1 FROM crm_doc_types')->fetchColumn();
    db()->prepare('INSERT INTO crm_doc_types (type_key, label, position) VALUES (?,?,?) ON DUPLICATE KEY UPDATE label = VALUES(label)')
        ->execute([$key, $label, $pos]);
    $st = db()->prepare('SELECT id FROM crm_doc_types WHERE type_key = ?');
    $st->execute([$key]);
    return (int) $st->fetchColumn();
}

/** All templates, each with its ordered list of merge variables. */
function templates_all(): array
{
    $tpls = db()->query('SELECT * FROM crm_doc_templates ORDER BY name')->fetchAll();
    $byTpl = [];
    foreach (db()->query('SELECT template_id, var_key, label, source, required FROM crm_doc_variables ORDER BY position, id') as $v) {
        $byTpl[(int) $v['template_id']][] = [
            'key' => $v['var_key'], 'label' => $v['label'], 'source' => $v['source'], 'required' => (int) $v['required'] === 1,
        ];
    }
    return array_map(fn ($t) => [
        'id'        => (int) $t['id'],
        'typeId'    => $t['type_id'] !== null ? (int) $t['type_id'] : null,
        'name'      => $t['name'],
        'body'      => $t['body'],
        'variables' => $byTpl[(int) $t['id']] ?? [],
        'updatedAt' => $t['updated_at'],
    ], $tpls);
}

/** Insert (id null) or update a template, replacing its variables. Returns id. */
function template_save(?int $id, array $b): int
{
    $pdo = db();
    $typeId = isset($b['typeId']) && $b['typeId'] !== null && $b['typeId'] !== '' ? (int) $b['typeId'] : null;
    $name = mb_substr(trim((string) ($b['name'] ?? '')), 0, 160);
    $body = (string) ($b['body'] ?? '');
    if ($id === null) {
        $pdo->prepare('INSERT INTO crm_doc_templates (type_id, name, body) VALUES (?,?,?)')->execute([$typeId, $name, $body]);
        $id = (int) $pdo->lastInsertId();
    } else {
        $pdo->prepare('UPDATE crm_doc_templates SET type_id = ?, name = ?, body = ? WHERE id = ?')->execute([$typeId, $name, $body, $id]);
    }
    $pdo->prepare('DELETE FROM crm_doc_variables WHERE template_id = ?')->execute([$id]);
    $ins = $pdo->prepare('INSERT INTO crm_doc_variables (template_id, var_key, label, source, required, position) VALUES (?,?,?,?,?,?)');
    $pos = 0;
    foreach ((is_array($b['variables'] ?? null) ? $b['variables'] : []) as $v) {
        if (!is_array($v)) continue;
        $key = mb_substr(trim((string) ($v['key'] ?? '')), 0, 60);
        if ($key === '') continue;
        $ins->execute([$id, $key, mb_substr((string) ($v['label'] ?? $key), 0, 160), mb_substr((string) ($v['source'] ?? 'manual'), 0, 40), !empty($v['required']) ? 1 : 0, $pos++]);
    }
    return $id;
}

/** Generated documents (the Lexique), newest first, with optional filters. */
function documents_all(array $q): array
{
    $where = [];
    $args = [];
    if (!empty($q['type_id'])) { $where[] = 'd.type_id = ?'; $args[] = (int) $q['type_id']; }
    if (!empty($q['prospect'])) { $where[] = 'd.prospect = ?'; $args[] = (string) $q['prospect']; }
    if (!empty($q['status'])) { $where[] = 'd.status = ?'; $args[] = (string) $q['status']; }
    $sql = 'SELECT d.id, d.type_id, d.template_id, d.name, d.prospect, d.stage_label, d.status, d.created_by, d.created_at, t.label AS type_label
            FROM crm_documents d LEFT JOIN crm_doc_types t ON t.id = d.type_id';
    if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
    $sql .= ' ORDER BY d.created_at DESC, d.id DESC';
    $st = db()->prepare($sql);
    $st->execute($args);
    return array_map(fn ($r) => [
        'id'         => (int) $r['id'],
        'typeId'     => $r['type_id'] !== null ? (int) $r['type_id'] : null,
        'typeLabel'  => $r['type_label'],
        'templateId' => $r['template_id'] !== null ? (int) $r['template_id'] : null,
        'name'       => $r['name'],
        'prospect'   => $r['prospect'],
        'stageLabel' => $r['stage_label'],
        'status'     => $r['status'],
        'createdBy'  => $r['created_by'],
        'createdAt'  => $r['created_at'],
    ], $st->fetchAll());
}

/** One generated document, including its merged HTML body, or null. */
function document_get(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM crm_documents WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
    if (!$r) return null;
    return [
        'id'         => (int) $r['id'],
        'typeId'     => $r['type_id'] !== null ? (int) $r['type_id'] : null,
        'templateId' => $r['template_id'] !== null ? (int) $r['template_id'] : null,
        'name'       => $r['name'],
        'prospect'   => $r['prospect'],
        'stageLabel' => $r['stage_label'],
        'status'     => $r['status'],
        'body'       => $r['body'],
        'createdBy'  => $r['created_by'],
        'createdAt'  => $r['created_at'],
    ];
}

/** Store a generated (client-merged) document in the Lexique; returns its id. */
function document_save(array $b, ?string $user): int
{
    $statuses = ['brouillon', 'genere', 'envoye', 'signe'];
    $typeId = isset($b['typeId']) && $b['typeId'] !== null && $b['typeId'] !== '' ? (int) $b['typeId'] : null;
    $tplId  = isset($b['templateId']) && $b['templateId'] !== null && $b['templateId'] !== '' ? (int) $b['templateId'] : null;
    $status = in_array($b['status'] ?? '', $statuses, true) ? $b['status'] : 'genere';
    db()->prepare('INSERT INTO crm_documents (type_id, template_id, name, prospect, stage_label, status, body, created_by) VALUES (?,?,?,?,?,?,?,?)')
        ->execute([
            $typeId,
            $tplId,
            mb_substr(trim((string) ($b['name'] ?? 'Document')), 0, 200),
            isset($b['prospect']) && $b['prospect'] !== null && $b['prospect'] !== '' ? mb_substr((string) $b['prospect'], 0, 200) : null,
            isset($b['stageLabel']) && $b['stageLabel'] !== null && $b['stageLabel'] !== '' ? mb_substr((string) $b['stageLabel'], 0, 160) : null,
            $status,
            (string) ($b['body'] ?? ''),
            $user !== null ? mb_substr($user, 0, 160) : null,
        ]);
    return (int) db()->lastInsertId();
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = preg_replace('#^.*/api#', '', $path);
$path = '/' . trim($path, '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    /* --- auth endpoints (no session required) --- */
    if ($method === 'POST' && $path === '/login') {
        $body = json_decode(file_get_contents('php://input') ?: 'null', true);
        $email = is_array($body) ? strtolower(trim((string) ($body['email'] ?? ''))) : '';
        $pw = is_array($body) ? (string) ($body['password'] ?? '') : '';
        $u = $email !== '' ? crm_find_user($email) : null;
        if (!$u || (int) $u['active'] !== 1 || $pw === '' || !password_verify($pw, (string) $u['password_hash'])) {
            crm_log($u ? (int) $u['id'] : null, $email, 'failure');
            usleep(300000); // small delay to blunt brute-force attempts
            out(['error' => 'bad_credentials'], 401);
        }
        session_regenerate_id(true);
        $_SESSION['crm_auth'] = true;
        $_SESSION['crm_user_id'] = (int) $u['id'];
        db()->prepare('UPDATE crm_users SET last_login_at = NOW() WHERE id = ?')->execute([(int) $u['id']]);
        crm_log((int) $u['id'], $email, 'success');
        out(['ok' => true, 'user' => ['name' => $u['name'], 'email' => $u['email'], 'role' => $u['role']]]);
    }
    if ($method === 'POST' && $path === '/logout') {
        if (!empty($_SESSION['crm_user_id'])) {
            $st = db()->prepare('SELECT email FROM crm_users WHERE id = ?');
            $st->execute([(int) $_SESSION['crm_user_id']]);
            crm_log((int) $_SESSION['crm_user_id'], (string) ($st->fetchColumn() ?: ''), 'logout');
        }
        $_SESSION = [];
        session_destroy();
        out(['ok' => true]);
    }
    if ($method === 'GET' && $path === '/session') {
        $u = crm_authenticated() ? crm_current_user() : null;
        out([
            'authenticated' => (bool) $u,
            'user' => $u ? ['name' => $u['name'], 'email' => $u['email'], 'role' => $u['role']] : null,
        ]);
    }
    // Set/reset a consultant's password from the login form, then sign them in.
    // NOTE: no secondary check — anyone who knows a consultant's e-mail can reset
    // that account's password (account-takeover risk accepted for convenience).
    // Re-introduce a guard (admin code / e-mail link) to harden this.
    if ($method === 'POST' && $path === '/reset-password') {
        $body = json_decode(file_get_contents('php://input') ?: 'null', true);
        $email = is_array($body) ? strtolower(trim((string) ($body['email'] ?? ''))) : '';
        $pw    = is_array($body) ? (string) ($body['password'] ?? '') : '';
        if (strlen($pw) < 6) out(['error' => 'weak_password'], 422);
        $u = $email !== '' ? crm_find_user($email) : null;
        if (!$u) out(['error' => 'user_not_found'], 404);
        $uid = (int) $u['id'];
        db()->prepare('UPDATE crm_users SET password_hash = ?, active = 1, last_login_at = NOW() WHERE id = ?')
            ->execute([password_hash($pw, PASSWORD_BCRYPT), $uid]);
        crm_log($uid, $email, 'reset');
        // sign the consultant in immediately
        session_regenerate_id(true);
        $_SESSION['crm_auth'] = true;
        $_SESSION['crm_user_id'] = $uid;
        crm_log($uid, $email, 'success');
        out(['ok' => true, 'user' => ['name' => $u['name'], 'email' => $u['email'], 'role' => $u['role']]]);
    }

    /* --- everything below requires an authenticated consultant --- */
    require_crm_auth();

    if ($method === 'GET' && ($path === '/state' || $path === '/')) {
        out(read_state());
    }
    if ($method === 'PUT' && $path === '/state') {
        $body = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($body)) out(['error' => 'bad_body'], 422);
        write_state($body);
        out(['ok' => true]);
    }

    /* --- emplacements / opportunités d'ouverture (cd_opportunities) --- */
    if ($method === 'GET' && $path === '/opportunities') {
        out(['opportunities' => opps_all()]);
    }
    if ($method === 'POST' && $path === '/opportunities') {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        out(['ok' => true, 'id' => opp_save(null, $b)]);
    }
    if ($method === 'PUT' && preg_match('#^/opportunities/(\d+)$#', $path, $m)) {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        opp_save((int) $m[1], $b);
        out(['ok' => true]);
    }
    if ($method === 'POST' && preg_match('#^/opportunities/(\d+)/archive$#', $path, $m)) {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        $arch = (is_array($b) && !empty($b['archived'])) ? 1 : 0;
        db()->prepare('UPDATE cd_opportunities SET archived = ? WHERE id = ?')->execute([$arch, (int) $m[1]]);
        out(['ok' => true]);
    }
    if ($method === 'DELETE' && preg_match('#^/opportunities/(\d+)$#', $path, $m)) {
        db()->prepare('DELETE FROM cd_opportunities WHERE id = ?')->execute([(int) $m[1]]);
        out(['ok' => true]);
    }
    if ($method === 'POST' && preg_match('#^/opportunities/(\d+)/photo$#', $path, $m)) {
        out(opp_photo((int) $m[1]));
    }

    /* --- Lexique documentaire : types --- */
    if ($method === 'GET' && $path === '/doc-types') {
        out(['types' => doc_types_all()]);
    }
    if ($method === 'POST' && $path === '/doc-types') {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        out(['ok' => true, 'id' => doc_type_save($b)]);
    }

    /* --- Publipostage : modèles + variables --- */
    if ($method === 'GET' && $path === '/doc-templates') {
        out(['templates' => templates_all()]);
    }
    if ($method === 'POST' && $path === '/doc-templates') {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        out(['ok' => true, 'id' => template_save(null, $b)]);
    }
    if ($method === 'PUT' && preg_match('#^/doc-templates/(\d+)$#', $path, $m)) {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        template_save((int) $m[1], $b);
        out(['ok' => true]);
    }
    if ($method === 'DELETE' && preg_match('#^/doc-templates/(\d+)$#', $path, $m)) {
        db()->prepare('DELETE FROM crm_doc_templates WHERE id = ?')->execute([(int) $m[1]]);
        out(['ok' => true]);
    }

    /* --- Documents générés (le Lexique) --- */
    if ($method === 'GET' && $path === '/documents') {
        out(['documents' => documents_all($_GET)]);
    }
    if ($method === 'GET' && preg_match('#^/documents/(\d+)$#', $path, $m)) {
        $d = document_get((int) $m[1]);
        if (!$d) out(['error' => 'not_found'], 404);
        out(['document' => $d]);
    }
    if ($method === 'POST' && $path === '/documents') {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $u = crm_current_user();
        out(['ok' => true, 'id' => document_save($b, $u['name'] ?? null)]);
    }
    if ($method === 'PUT' && preg_match('#^/documents/(\d+)/status$#', $path, $m)) {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        $statuses = ['brouillon', 'genere', 'envoye', 'signe'];
        $status = (is_array($b) && in_array($b['status'] ?? '', $statuses, true)) ? $b['status'] : null;
        if ($status === null) out(['error' => 'bad_status'], 422);
        db()->prepare('UPDATE crm_documents SET status = ? WHERE id = ?')->execute([$status, (int) $m[1]]);
        out(['ok' => true]);
    }
    if ($method === 'DELETE' && preg_match('#^/documents/(\d+)$#', $path, $m)) {
        db()->prepare('DELETE FROM crm_documents WHERE id = ?')->execute([(int) $m[1]]);
        out(['ok' => true]);
    }

    out(['error' => 'not_found', 'path' => $path], 404);
} catch (Throwable $e) {
    out(['error' => 'server_error', 'message' => $e->getMessage()], 500);
}

function read_state(): array
{
    $pdo = db();
    // stages + their docs
    $stages = [];
    $srows = $pdo->query('SELECT * FROM crm_stages ORDER BY position')->fetchAll();
    $docsByStage = [];
    foreach ($pdo->query('SELECT * FROM crm_stage_docs ORDER BY stage_id, position')->fetchAll() as $d) {
        $docsByStage[$d['stage_id']][] = ['name' => $d['name'], 'required' => (bool) $d['required']];
    }
    foreach ($srows as $s) {
        $stages[] = [
            'name' => $s['name'], 'blocking' => (bool) $s['blocking'],
            'subject' => $s['email_subject'], 'body' => $s['email_body'] ?? '',
            'docs' => $docsByStage[$s['id']] ?? [],
        ];
    }
    // zones
    $zones = array_map(fn($z) => [
        'name' => $z['name'], 'type' => $z['type'], 'kind' => $z['kind'], 'meta' => $z['meta'],
    ], $pdo->query('SELECT * FROM crm_zones ORDER BY position')->fetchAll());
    // candidates + notes + docs
    $notesByCand = [];
    foreach ($pdo->query('SELECT * FROM crm_notes ORDER BY candidate_id, position')->fetchAll() as $n) {
        $notesByCand[$n['candidate_id']][] = ['text' => $n['body'], 'private' => (bool) $n['is_private'], 'author' => $n['author'], 'date' => $n['date_label']];
    }
    $docsByCand = [];
    foreach ($pdo->query('SELECT * FROM crm_candidate_docs')->fetchAll() as $d) {
        $docsByCand[$d['candidate_id']][$d['stage_idx'] . '|' . $d['doc_name']] = ['received' => (bool) $d['received'], 'file' => $d['file_name']];
    }
    $candidates = [];
    foreach ($pdo->query('SELECT * FROM crm_candidates ORDER BY position')->fetchAll() as $c) {
        $candidates[] = [
            'name' => $c['name'], 'zone' => $c['zone'], 'stageIdx' => (int) $c['stage_idx'],
            'waiting' => (bool) $c['waiting'], 'updated' => $c['updated_label'],
            'docState' => $docsByCand[$c['id']] ?? (object) [],
            'notes' => $notesByCand[$c['id']] ?? [],
            'closed' => (bool) $c['closed'], 'closureNote' => $c['closure_note'] ?? '', 'closedDate' => $c['closed_date'] ?? '',
        ];
    }
    return ['stages' => $stages, 'candidates' => $candidates, 'zones' => $zones];
}

function write_state(array $st): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach (['crm_candidate_docs', 'crm_notes', 'crm_candidates', 'crm_stage_docs', 'crm_stages', 'crm_zones'] as $t) {
            $pdo->exec("DELETE FROM $t");
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');

        $insStage = $pdo->prepare('INSERT INTO crm_stages (position,name,blocking,email_subject,email_body) VALUES (?,?,?,?,?)');
        $insDoc = $pdo->prepare('INSERT INTO crm_stage_docs (stage_id,position,name,required) VALUES (?,?,?,?)');
        foreach (($st['stages'] ?? []) as $i => $s) {
            $insStage->execute([$i, (string) ($s['name'] ?? ''), !empty($s['blocking']) ? 1 : 0, (string) ($s['subject'] ?? ''), (string) ($s['body'] ?? '')]);
            $sid = (int) $pdo->lastInsertId();
            foreach (($s['docs'] ?? []) as $di => $d) {
                $insDoc->execute([$sid, $di, (string) ($d['name'] ?? ''), !empty($d['required']) ? 1 : 0]);
            }
        }

        $insZone = $pdo->prepare('INSERT INTO crm_zones (position,name,type,kind,meta) VALUES (?,?,?,?,?)');
        foreach (($st['zones'] ?? []) as $i => $z) {
            $kind = in_array($z['kind'] ?? '', ['available', 'shop', 'target'], true) ? $z['kind'] : 'target';
            $insZone->execute([$i, (string) ($z['name'] ?? ''), (string) ($z['type'] ?? ''), $kind, (string) ($z['meta'] ?? '')]);
        }

        $insCand = $pdo->prepare('INSERT INTO crm_candidates (position,name,zone,stage_idx,waiting,updated_label,closed,closure_note,closed_date) VALUES (?,?,?,?,?,?,?,?,?)');
        $insNote = $pdo->prepare('INSERT INTO crm_notes (candidate_id,position,body,is_private,author,date_label) VALUES (?,?,?,?,?,?)');
        $insCDoc = $pdo->prepare('INSERT INTO crm_candidate_docs (candidate_id,stage_idx,doc_name,file_name,received) VALUES (?,?,?,?,?)');
        foreach (($st['candidates'] ?? []) as $i => $c) {
            $insCand->execute([
                $i, (string) ($c['name'] ?? ''), (string) ($c['zone'] ?? ''), (int) ($c['stageIdx'] ?? 0),
                !empty($c['waiting']) ? 1 : 0, (string) ($c['updated'] ?? ''),
                !empty($c['closed']) ? 1 : 0, (string) ($c['closureNote'] ?? ''), (string) ($c['closedDate'] ?? ''),
            ]);
            $cid = (int) $pdo->lastInsertId();
            foreach (($c['notes'] ?? []) as $ni => $n) {
                $insNote->execute([$cid, $ni, (string) ($n['text'] ?? ''), !empty($n['private']) ? 1 : 0, (string) ($n['author'] ?? ''), (string) ($n['date'] ?? '')]);
            }
            foreach ((array) ($c['docState'] ?? []) as $key => $d) {
                if (!is_array($d) || empty($d['received'])) continue;
                $parts = explode('|', (string) $key, 2);
                $stageIdx = (int) ($parts[0] ?? 0);
                $docName = $parts[1] ?? '';
                $insCDoc->execute([$cid, $stageIdx, $docName, (string) ($d['file'] ?? ''), 1]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}
