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

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = array_map('trim', explode(',', (string) ($config['cors_origins'] ?? '')));
if ($origin && in_array($origin, $allowed, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Vary: Origin');
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Headers: Content-Type');
    header('Access-Control-Allow-Methods: GET, PUT, OPTIONS');
}
header('Content-Type: application/json; charset=utf-8');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') { http_response_code(204); exit; }

function out($d, int $c = 200): void { http_response_code($c); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = preg_replace('#^.*/api#', '', $path);
$path = '/' . trim($path, '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if ($method === 'GET' && ($path === '/state' || $path === '/')) {
        out(read_state());
    }
    if ($method === 'PUT' && $path === '/state') {
        $body = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($body)) out(['error' => 'bad_body'], 422);
        write_state($body);
        out(['ok' => true]);
    }
    // Emplacements disponibles proposés sur la page franchise. Volontairement
    // hors de /state : une mise à jour ciblée, sans réécriture globale.
    if ($method === 'GET' && $path === '/opportunities') {
        out(['opportunities' => read_opportunities()]);
    }
    if ($method === 'PUT' && $path === '/opportunities') {
        $body = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($body) || !isset($body['id'])) out(['error' => 'bad_body'], 422);
        $st = db()->prepare("UPDATE cd_opportunities SET on_landing = ? WHERE id = ? AND kind = 'avail'");
        $st->execute([!empty($body['onLanding']) ? 1 : 0, (int) $body['id']]);
        out(['ok' => true, 'updated' => $st->rowCount()]);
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
            // l'e-mail relie le candidat au lead de la landing et au compte portail :
            // il doit faire l'aller-retour, sinon l'enregistrement du CRM le perd.
            'name' => $c['name'], 'email' => $c['email'], 'zone' => $c['zone'], 'stageIdx' => (int) $c['stage_idx'],
            'waiting' => (bool) $c['waiting'], 'updated' => $c['updated_label'],
            'docState' => $docsByCand[$c['id']] ?? (object) [],
            'notes' => $notesByCand[$c['id']] ?? [],
            'closed' => (bool) $c['closed'], 'closureNote' => $c['closure_note'] ?? '', 'closedDate' => $c['closed_date'] ?? '',
        ];
    }
    return ['stages' => $stages, 'candidates' => $candidates, 'zones' => $zones];
}

/**
 * Opportunités « disponibles » (cd_opportunities) et leur publication sur la landing.
 * Tant que la migration landing-zones.sql n'est pas passée, la colonne on_landing
 * manque : on liste quand même les emplacements, tous non publiés, plutôt que de
 * renvoyer une erreur qui viderait l'écran.
 */
function read_opportunities(): array
{
    $pdo = db();
    $hasFlag = true;
    try {
        $rows = $pdo->query(
            "SELECT id, city, spot, surface, completion, status, on_landing
               FROM cd_opportunities WHERE kind = 'avail' ORDER BY position"
        )->fetchAll();
    } catch (Throwable $e) {
        $hasFlag = false;
        $rows = $pdo->query(
            "SELECT id, city, spot, surface, completion, status
               FROM cd_opportunities WHERE kind = 'avail' ORDER BY position"
        )->fetchAll();
    }
    return array_map(fn($o) => [
        'id' => (int) $o['id'],
        'name' => trim($o['city'] . ' — ' . $o['spot']),
        'meta' => trim($o['surface'] . ' · ' . $o['completion']),
        'status' => $o['status'],
        'onLanding' => $hasFlag && (bool) $o['on_landing'],
        'ready' => $hasFlag,
    ], $rows);
}

function write_state(array $st): void
{
    // Garde-fou : l'écriture remplace TOUT le CRM. Un corps tronqué (requête
    // interrompue, appel mal formé) ne doit pas effacer étapes et candidats.
    if (!isset($st['stages']) || !is_array($st['stages']) || $st['stages'] === []
        || !isset($st['candidates']) || !is_array($st['candidates'])) {
        out(['error' => 'incomplete_state', 'message' => 'État incomplet : « stages » et « candidates » sont requis.'], 422);
    }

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

        $insCand = $pdo->prepare('INSERT INTO crm_candidates (position,name,email,zone,stage_idx,waiting,updated_label,closed,closure_note,closed_date) VALUES (?,?,?,?,?,?,?,?,?,?)');
        $insNote = $pdo->prepare('INSERT INTO crm_notes (candidate_id,position,body,is_private,author,date_label) VALUES (?,?,?,?,?,?)');
        $insCDoc = $pdo->prepare('INSERT INTO crm_candidate_docs (candidate_id,stage_idx,doc_name,file_name,received) VALUES (?,?,?,?,?)');
        foreach (($st['candidates'] ?? []) as $i => $c) {
            $email = trim((string) ($c['email'] ?? ''));
            $insCand->execute([
                $i, (string) ($c['name'] ?? ''), $email !== '' ? $email : null, (string) ($c['zone'] ?? ''), (int) ($c['stageIdx'] ?? 0),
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
