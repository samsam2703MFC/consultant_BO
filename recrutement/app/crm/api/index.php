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

// Production : jamais d'erreur PHP dans la réponse JSON — tout au log serveur.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

require __DIR__ . '/db.php';
// Langue du candidat : traduction des messages (copie partagée, voir le fichier).
require_once __DIR__ . '/lib/traduction.php';
require_once __DIR__ . '/lib/sms.php';
require_once __DIR__ . '/lib/meta_graph.php';
require_once __DIR__ . '/lib/formulaires.php';
require_once __DIR__ . '/lib/projets.php';
require_once __DIR__ . '/lib/newsletters.php';
$config = require __DIR__ . '/config.php';

// Dedicated session name so the consultant login never collides with the
// candidate portal session on a shared domain.
session_name('crm_sid');
// Cookie durci : HttpOnly + SameSite=Lax (anti-CSRF de base sur les routes
// mutantes) + Secure dès que la connexion est en HTTPS (détection proxy
// incluse) — conditionnel pour ne pas casser le développement en http://.
$secureCookie = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_set_cookie_params(['lifetime' => 0, 'path' => '/', 'secure' => $secureCookie, 'httponly' => true, 'samesite' => 'Lax']);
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

function out($d, int $c = 200): void
{
    $j = json_encode($d, JSON_UNESCAPED_UNICODE);
    if ($j === false) {
        // Un seul octet hors UTF-8 (un nom importé en latin1…) faisait échouer
        // TOUTE la réponse : corps vide, et l'écran concluait « Aucun
        // emplacement ». On remplace l'octet fautif (« � ») et on le dit au journal.
        error_log('crm api: réponse JSON réparée (' . json_last_error_msg() . ') ' . ($_SERVER['REQUEST_METHOD'] ?? '') . ' ' . ($_SERVER['REQUEST_URI'] ?? ''));
        $j = json_encode($d, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        if ($j === false) { $c = 500; $j = '{"error":"encodage"}'; }
    }
    http_response_code($c); echo $j; exit;
}

/**
 * Corps JSON de la requête, toujours un tableau.
 *
 * Cette fonction était APPELÉE par /newsletter sans avoir jamais été écrite :
 * l'envoi groupé tombait donc en erreur fatale dès le premier essai. Un
 * corps absent ou mal formé rend un tableau vide plutôt qu'une exception —
 * les routes valident déjà champ par champ et savent quoi répondre.
 */
function body(): array
{
    $raw = file_get_contents('php://input');
    $d = json_decode($raw !== false ? $raw : 'null', true);
    return is_array($d) ? $d : [];
}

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
    return $u ? crm_admin_si_aucun($u) : null;
}

/**
 * Un CRM sans aucun administrateur actif est un CRM verrouillé : seuls les
 * administrateurs gèrent les comptes (Paramètres → Consultants), donc
 * personne ne pouvait plus en nommer un — c'était le cas d'une équipe d'un
 * seul compte, créé « consultant » (décision client, oct. 2026). Le compte
 * connecté le devient alors, de façon durable et tracée dans le journal
 * d'audit. Dès qu'un administrateur actif existe, rien ne change.
 */
function crm_admin_si_aucun(array $u): array
{
    if (($u['role'] ?? '') === 'admin') return $u;
    static $promu = [];
    $id = (int) $u['id'];
    if (!array_key_exists($id, $promu)) {
        $promu[$id] = false;
        try {
            $n = (int) db()->query("SELECT COUNT(*) FROM crm_users WHERE active = 1 AND role = 'admin'")->fetchColumn();
            if ($n === 0) {
                db()->prepare("UPDATE crm_users SET role = 'admin' WHERE id = ? AND active = 1")->execute([$id]);
                audit_log('role_auto_admin', 'user', (string) ($u['email'] ?? ''), ['raison' => 'aucun administrateur actif'],
                    ['id' => $id, 'name' => (string) ($u['name'] ?? ''), 'email' => (string) ($u['email'] ?? '')]);
                $promu[$id] = true;
            }
        } catch (Throwable $e) { /* rôle inchangé : on ne promeut pas dans le doute */ }
    }
    if ($promu[$id]) $u['role'] = 'admin';
    return $u;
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

/* ---- Vidéothèque de l'espace candidat (cd_videos) -------------------------
 * Gérée depuis Paramètres → Vidéothèque. La colonne video_url (lien YouTube/
 * Vimeo/mp4) s'ajoute toute seule : sans lien, la vidéo reste « à cocher vu ». */
function ensure_portal_videos_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $has = (bool) db()->query("SHOW COLUMNS FROM cd_videos LIKE 'video_url'")->fetch();
        if (!$has) db()->exec('ALTER TABLE cd_videos ADD COLUMN video_url VARCHAR(500) NULL');
    } catch (Throwable $e) { /* table absente : les routes renverront vide */ }
}

function portal_video_row(array $r): array
{
    return [
        'id' => (int) $r['id'], 'position' => (int) $r['position'],
        'title' => (string) $r['title'], 'duration' => (string) $r['duration'],
        'url' => (string) ($r['video_url'] ?? ''),
        'requiresN2' => (int) ($r['requires_n2'] ?? 0) === 1,
    ];
}

/** « Mes documents » de l'espace candidat (cd_documents) — gérés depuis les
 *  paramètres du CRM. La table vient du schéma portail ; on la crée si le
 *  serveur n'a jamais importé ce schéma. */
function ensure_portal_docs_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        db()->exec(
            "CREATE TABLE IF NOT EXISTS cd_documents (
               id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
               position    TINYINT UNSIGNED NOT NULL,
               title       VARCHAR(160) NOT NULL,
               meta        VARCHAR(160) NOT NULL,
               status      ENUM('lu','a_lire','signe') NOT NULL DEFAULT 'a_lire',
               icon        VARCHAR(40)  NOT NULL DEFAULT 'file',
               requires_n2 TINYINT(1)   NOT NULL DEFAULT 0,
               legal_note  VARCHAR(255) NULL
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
    } catch (Throwable $e) { /* droits manquants : les routes renverront vide */ }
}

function portal_doc_row(array $r): array
{
    return [
        'id' => (int) $r['id'], 'position' => (int) $r['position'],
        'title' => (string) $r['title'], 'meta' => (string) $r['meta'],
        'requiresN2' => (int) ($r['requires_n2'] ?? 0) === 1,
        'legalNote' => (string) ($r['legal_note'] ?? ''),
    ];
}



/* ---- Formulaires du parcours (crm_forms / crm_form_fields) ----------------
 * Les questions posées au candidat étaient écrites en dur dans le portail :
 * en changer une demandait un déploiement. Elles vivent maintenant en base,
 * regroupées en formulaires que l'on rattache à une étape (micro-module
 * « Questionnaire », config.formId). */
const FORM_FIELD_TYPES = ['text', 'textarea', 'choice', 'multi', 'bool', 'number', 'date', 'datetime', 'periode', 'trimestre', 'experience', 'rendezvous', 'dispo', 'section', 'photo'];

function ensure_forms_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    db()->exec(
        'CREATE TABLE IF NOT EXISTS crm_forms (
           id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
           position   INT UNSIGNED NOT NULL DEFAULT 0,
           name       VARCHAR(160) NOT NULL,
           intro      VARCHAR(500) NOT NULL DEFAULT \'\',
           archived   TINYINT(1)   NOT NULL DEFAULT 0,
           created_by VARCHAR(160) NOT NULL DEFAULT \'\',
           created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    db()->exec(
        'CREATE TABLE IF NOT EXISTS crm_form_fields (
           id       INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
           form_id  INT UNSIGNED NOT NULL,
           position INT UNSIGNED NOT NULL DEFAULT 0,
           label    VARCHAR(255) NOT NULL,
           ftype    VARCHAR(20)  NOT NULL DEFAULT \'text\',
           options  TEXT         NULL,
           required TINYINT(1)   NOT NULL DEFAULT 0,
           help     VARCHAR(255) NOT NULL DEFAULT \'\',
           KEY idx_form_fields_form (form_id)
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    // Pondération : { « libellé de l'option » : points }. Seuls les champs à
    // choix sont notés — pondérer du texte libre demanderait d'interpréter,
    // donc d'arbitrer.
    try {
        $has = db()->query("SHOW COLUMNS FROM crm_form_fields LIKE 'points'")->fetch();
        if (!$has) db()->exec('ALTER TABLE crm_form_fields ADD COLUMN points TEXT NULL');
    } catch (Throwable $e) { /* colonne déjà là : sans gravité */ }
    // Jetons nominatifs des pages publiques de questionnaire. Un jeton = un
    // formulaire + un candidat ; il n'ouvre rien d'autre.
    try {
        db()->exec(
            'CREATE TABLE IF NOT EXISTS crm_form_tokens (
               id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
               form_id    INT UNSIGNED NOT NULL,
               email      VARCHAR(190) NOT NULL,
               candidate  VARCHAR(190) NOT NULL DEFAULT \'\',
               token_hash CHAR(64)     NOT NULL,
               expires_at DATETIME     NOT NULL,
               used_at    DATETIME     NULL,
               created_by VARCHAR(160) NOT NULL DEFAULT \'\',
               created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
               KEY idx_form_tok (token_hash),
               KEY idx_form_tok_email (email)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
    } catch (Throwable $e) { /* déjà créée / droits : sans gravité */ }
    // Première ouverture du lien (page publique) : la preuve que l'e-mail qui le
    // porte est arrivé — seul le destinataire a ce lien. Posée par les deux
    // pages publiques (CRM et espace candidat), jamais effacée.
    try {
        $has = db()->query("SHOW COLUMNS FROM crm_form_tokens LIKE 'opened_at'")->fetch();
        if (!$has) db()->exec('ALTER TABLE crm_form_tokens ADD COLUMN opened_at DATETIME NULL');
    } catch (Throwable $e) { /* colonne déjà là : sans gravité */ }
    // Réponses déposées depuis l'espace candidat : le portail est une autre
    // application, sur une autre racine — il ne peut pas appeler le moteur de
    // classement du CRM. Il dépose donc une ligne ici, et le CRM la traite à sa
    // prochaine lecture d'état. Un seul moteur de score, quel que soit le canal.
    try {
        db()->exec(
            'CREATE TABLE IF NOT EXISTS crm_form_score_queue (
               id        INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
               form_id   INT UNSIGNED NOT NULL,
               email     VARCHAR(190) NOT NULL,
               source    VARCHAR(80)  NOT NULL DEFAULT \'Espace candidat\',
               queued_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
               UNIQUE KEY uq_score_queue (form_id, email)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
    } catch (Throwable $e) { /* déjà créée / droits : sans gravité */ }
}

/**
 * Traite les questionnaires remplis depuis l'espace candidat.
 *
 * Appelée à chaque lecture d'état : le classement n'a d'importance qu'au moment
 * où un consultant regarde, un léger différé est donc sans conséquence. Chaque
 * ligne est retirée de la file quoi qu'il arrive — un formulaire non pondéré ou
 * un candidat introuvable ne doit pas rester à tourner en boucle.
 */
function form_score_drain(int $max = 20): void
{
    try {
        $rows = db()->query('SELECT * FROM crm_form_score_queue ORDER BY id LIMIT ' . max(1, $max))->fetchAll();
    } catch (Throwable $e) { return; }
    if (!$rows) return;
    $forms = [];
    foreach (forms_all(true) as $f) $forms[(int) $f['id']] = $f;
    $del = db()->prepare('DELETE FROM crm_form_score_queue WHERE id = ?');
    foreach ($rows as $r) {
        try {
            $def = $forms[(int) $r['form_id']] ?? null;
            if ($def) {
                $q = db()->prepare('SELECT field_id, value FROM crm_form_answers WHERE form_id = ? AND email = ?');
                $q->execute([(int) $r['form_id'], (string) $r['email']]);
                $values = [];
                foreach ($q->fetchAll() as $a) $values[(int) $a['field_id']] = (string) $a['value'];
                if ($values) form_score_apply($def, $values, (string) $r['email'], '', (string) $r['source']);
            }
        } catch (Throwable $e) { error_log('score queue: ' . $e->getMessage()); }
        try { $del->execute([(int) $r['id']]); } catch (Throwable $e) { /* réessai au prochain passage */ }
    }
}

/** Empreinte d'un jeton de questionnaire (jamais stocké en clair). */
/* ==================================================================
 * JOURNÉES D'IMMERSION EN BOUTIQUE
 *
 * Une JOURNÉE (crm_immersion_days) = un candidat, une date, un point de
 * vente. Elle porte N ÉVALUATIONS (crm_immersion_evals), une par
 * accompagnant : plusieurs personnes peuvent encadrer la même journée et
 * chacune note ce qu'elle a vu. C'est aussi ce qui rend le calibrage
 * possible — deux regards sur la même journée se comparent.
 *
 * L'accompagnant est souvent un franchisé SANS compte CRM. Il reçoit donc
 * un lien nominatif à jeton, comme les questionnaires candidats, et
 * remplit sa fiche sans se connecter. Le jeton n'ouvre QUE son évaluation.
 *
 * Ce document ne sort jamais vers le candidat : aucune route publique
 * candidat ne le lit, il n'entre dans aucune pièce jointe d'étape.
 * ================================================================== */

function ensure_immersion_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        db()->exec(
            'CREATE TABLE IF NOT EXISTS crm_immersion_days (
               id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
               candidate  VARCHAR(190) NOT NULL,
               day_date   DATE         NOT NULL,
               opp_id     INT UNSIGNED NULL,
               spot_label VARCHAR(190) NOT NULL DEFAULT \'\',
               created_by VARCHAR(160) NOT NULL DEFAULT \'\',
               created_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
               KEY idx_imm_day_cand (candidate),
               KEY idx_imm_day_date (day_date)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
    } catch (Throwable $e) { /* déjà créée / droits : sans gravité */ }
    try {
        db()->exec(
            'CREATE TABLE IF NOT EXISTS crm_immersion_evals (
               id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
               day_id        INT UNSIGNED NOT NULL,
               host_name     VARCHAR(190) NOT NULL,
               host_role     VARCHAR(120) NOT NULL DEFAULT \'\',
               host_email    VARCHAR(190) NOT NULL,
               token_hash    CHAR(64)     NOT NULL,
               expires_at    DATETIME     NOT NULL,
               sent_at       DATETIME     NULL,
               arrivee       VARCHAR(5)   NOT NULL DEFAULT \'\',
               depart        VARCHAR(5)   NOT NULL DEFAULT \'\',
               q1            TINYINT UNSIGNED NULL,
               q2            TINYINT UNSIGNED NULL,
               q3            TINYINT UNSIGNED NULL,
               q4            TINYINT UNSIGNED NULL,
               q5            TINYINT UNSIGNED NULL,
               score         TINYINT UNSIGNED NULL,
               decision      VARCHAR(6)   NOT NULL DEFAULT \'\',
               justification TEXT         NULL,
               verbatim      TEXT         NULL,
               a_creuser     TEXT         NULL,
               piece_jointe  VARCHAR(255) NOT NULL DEFAULT \'\',
               submitted_at  DATETIME     NULL,
               created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
               KEY idx_imm_ev_day (day_id),
               KEY idx_imm_ev_tok (token_hash)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
    } catch (Throwable $e) { /* idem */ }
}

/** Le jeton d'une évaluation. Sel distinct de celui des questionnaires :
 *  un jeton de formulaire ne doit jamais ouvrir une fiche d'évaluation. */
function immersion_token_hash(string $t): string
{
    return hash('sha256', 'immersion:' . trim($t));
}

/** Les quatre paliers de lecture du score (document métier « Fiche 3/3 »). */
function immersion_lecture(?int $score): array
{
    if ($score === null) return ['cle' => '', 'texte' => ''];
    if ($score >= 40) return ['cle' => 'solide', 'texte' => "Profil solide. Enchaîner rapidement sur le rendez-vous avec le conjoint."];
    if ($score >= 30) return ['cle' => 'apoint', 'texte' => "GO possible, mais avec un point identifié à creuser. La justification écrite devient déterminante."];
    if ($score >= 20) return ['cle' => 'doute',  'texte' => "Doute sérieux. Un GO à ce niveau doit être argumenté par écrit et validé par le responsable recrutement."];
    return ['cle' => 'nogo', 'texte' => "NO GO. On ne prolonge pas un dossier pour ne pas décevoir quelqu'un."];
}

/**
 * Décision consolidée d'une journée à plusieurs accompagnants.
 *
 * Le point délicat : deux accompagnants peuvent ne pas être d'accord.
 * Clôturer un candidat parce qu'un évaluateur sur trois a dit NO GO serait
 * brutal ; le passer en GO en ignorant un NO GO serait malhonnête. Quand
 * les avis divergent, RIEN ne se déclenche et l'arbitrage revient au
 * responsable recrutement — c'est une décision humaine, pas un calcul.
 */
function immersion_day_decision(array $evals): string
{
    $rendues = array_values(array_filter($evals, fn ($e) => $e['submitted_at'] !== null));
    if (!$rendues || count($rendues) !== count($evals)) return 'partiel';
    $go = 0; $no = 0;
    foreach ($rendues as $e) { if ($e['decision'] === 'GO') $go++; elseif ($e['decision'] === 'NOGO') $no++; }
    if ($go && !$no) return 'GO';
    if ($no && !$go) return 'NOGO';
    return 'divergent';
}

/** Une évaluation telle que la lit le CRM (jamais le jeton, jamais le hash). */
function immersion_eval_public(array $r): array
{
    $score = $r['score'] === null ? null : (int) $r['score'];
    return [
        'id' => (int) $r['id'],
        'dayId' => (int) $r['day_id'],
        'hostName' => (string) $r['host_name'],
        'hostRole' => (string) $r['host_role'],
        'hostEmail' => (string) $r['host_email'],
        'sentAt' => $r['sent_at'],
        'arrivee' => (string) $r['arrivee'],
        'depart' => (string) $r['depart'],
        'notes' => array_map(fn ($k) => $r[$k] === null ? null : (int) $r[$k], ['q1', 'q2', 'q3', 'q4', 'q5']),
        'score' => $score,
        'lecture' => immersion_lecture($score),
        'decision' => (string) $r['decision'],
        'justification' => (string) ($r['justification'] ?? ''),
        'verbatim' => (string) ($r['verbatim'] ?? ''),
        'aCreuser' => (string) ($r['a_creuser'] ?? ''),
        'pieceJointe' => (string) $r['piece_jointe'],
        'submittedAt' => $r['submitted_at'],
    ];
}

/** Les journées d'un candidat (ou toutes), évaluations comprises. */
function immersion_days(?string $candidate = null): array
{
    ensure_immersion_schema();
    if ($candidate !== null) {
        $st = db()->prepare('SELECT * FROM crm_immersion_days WHERE candidate = ? ORDER BY day_date DESC, id DESC');
        $st->execute([$candidate]);
    } else {
        $st = db()->query('SELECT * FROM crm_immersion_days ORDER BY day_date DESC, id DESC');
    }
    $days = $st->fetchAll() ?: [];
    if (!$days) return [];
    $ids = array_map(fn ($d) => (int) $d['id'], $days);
    $in = implode(',', array_fill(0, count($ids), '?'));
    $ev = db()->prepare("SELECT * FROM crm_immersion_evals WHERE day_id IN ($in) ORDER BY id");
    $ev->execute($ids);
    $parDay = [];
    foreach ($ev->fetchAll() ?: [] as $r) $parDay[(int) $r['day_id']][] = $r;
    $out = [];
    foreach ($days as $d) {
        $rows = $parDay[(int) $d['id']] ?? [];
        $rendus = array_values(array_filter($rows, fn ($r) => $r['submitted_at'] !== null));
        $moy = $rendus ? array_sum(array_map(fn ($r) => (int) $r['score'], $rendus)) / count($rendus) : null;
        $out[] = [
            'id' => (int) $d['id'],
            'candidate' => (string) $d['candidate'],
            'date' => (string) $d['day_date'],
            'oppId' => $d['opp_id'] === null ? null : (int) $d['opp_id'],
            'spot' => (string) $d['spot_label'],
            'createdBy' => (string) $d['created_by'],
            'createdAt' => (string) $d['created_at'],
            'evals' => array_map('immersion_eval_public', $rows),
            'decision' => immersion_day_decision($rows),
            'scoreMoyen' => $moy === null ? null : round($moy, 1),
        ];
    }
    return $out;
}

/** L'adresse du responsable recrutement — la même que partout ailleurs. */
function immersion_responsable(): string
{
    $v = trim((string) (setting('recruiter_email') ?: ''));
    return $v !== '' ? $v : 'franchise@atelierby.be';
}

/** Pose un rappel interne s'il n'y en a pas déjà un d'ouvert pour ce motif. */
function immersion_rappel(string $candidate, string $motif, int $jours): void
{
    try {
        ensure_reminders_schema();
        $st = db()->prepare("SELECT id FROM crm_reminders WHERE candidate = ? AND reason = ? AND status = 'ouvert' LIMIT 1");
        $st->execute([$candidate, $motif]);
        if ($st->fetch()) return;                 // déjà posé : on n'en empile pas deux
        db()->prepare('INSERT INTO crm_reminders (candidate, due_at, reason, priority, zone, created_by)
                       VALUES (?, (NOW() + INTERVAL ? DAY), ?, ?, ?, ?)')
            ->execute([$candidate, max(1, $jours), $motif, '', '', 'Immersion']);
    } catch (Throwable $e) { error_log('immersion_rappel: ' . $e->getMessage()); }
}

/**
 * Ce qui se passe quand une évaluation vient d'être rendue.
 *
 * Deux temps distincts. Le premier est individuel et systématique : le
 * responsable recrutement reçoit le score et la décision de CET
 * accompagnant. Le second n'a lieu que lorsque TOUTE la journée est
 * évaluée — tant qu'un accompagnant n'a pas rendu, on ne décide rien.
 *
 * Aucun message ne part vers le candidat, à aucun moment.
 */
function immersion_apres_evaluation(int $dayId): void
{
    ensure_immersion_schema();
    $ds = db()->prepare('SELECT * FROM crm_immersion_days WHERE id = ? LIMIT 1');
    $ds->execute([$dayId]);
    $day = $ds->fetch();
    if (!$day) return;
    $es = db()->prepare('SELECT * FROM crm_immersion_evals WHERE day_id = ? ORDER BY id');
    $es->execute([$dayId]);
    $evals = $es->fetchAll() ?: [];
    $cand = (string) $day['candidate'];
    $jour = (string) $day['day_date'];

    // 1. Le compte rendu au responsable, évaluation par évaluation.
    $dernier = null;
    foreach ($evals as $e) if ($e['submitted_at'] !== null) $dernier = $e;
    if ($dernier) {
        $sc = (int) $dernier['score'];
        $lec = immersion_lecture($sc);
        $dec = $dernier['decision'] === 'GO' ? 'GO' : 'NO GO';
        $corps = "Immersion du $jour — $cand\n"
            . 'Point de vente : ' . ($day['spot_label'] ?: '—') . "\n"
            . 'Accompagnant : ' . $dernier['host_name'] . ($dernier['host_role'] ? ' (' . $dernier['host_role'] . ')' : '') . "\n"
            . "Présence : {$dernier['arrivee']} → {$dernier['depart']}\n\n"
            . "Score : $sc/50 — {$lec['texte']}\n"
            . "Décision : $dec\n\n"
            . "Justification :\n" . trim((string) $dernier['justification']) . "\n";
        if (trim((string) $dernier['verbatim']) !== '') $corps .= "\nVerbatim du candidat :\n" . trim((string) $dernier['verbatim']) . "\n";
        if (trim((string) $dernier['a_creuser']) !== '') $corps .= "\nÀ creuser au prochain rendez-vous :\n" . trim((string) $dernier['a_creuser']) . "\n";
        $err = null;
        if (smtp_configured()) smtp_send(immersion_responsable(), "[Immersion] $cand — $sc/50 — $dec", $corps, $err, [], mail_html_for($corps));
    }

    // 2. La consolidation, seulement quand tout le monde a rendu.
    $verdict = immersion_day_decision($evals);
    if ($verdict === 'partiel') return;

    if ($verdict === 'GO') {
        // Un STATUT, pas une étape : ajouter une quinzième étape au parcours
        // aurait décalé tout le reste (décision client).
        try {
            db()->prepare('UPDATE crm_candidates SET lead_status = ? WHERE name = ?')
                ->execute(['RDV conjoint à planifier', $cand]);
        } catch (Throwable $e) { error_log('immersion GO statut: ' . $e->getMessage()); }
        immersion_rappel($cand, 'Immersion GO — planifier le RDV conjoint', 3);
        return;
    }

    if ($verdict === 'NOGO') {
        try {
            db()->prepare("UPDATE crm_candidates
                              SET closed = 1, closure_reason = ?, closed_date = CURDATE(), lead_status = ?
                            WHERE name = ?")
                ->execute(['Clôturé — motif immersion', 'Clôturé — motif immersion', $cand]);
        } catch (Throwable $e) { error_log('immersion NOGO clôture: ' . $e->getMessage()); }
        return;
    }

    // Avis divergents : on ne décide RIEN. Clôturer un candidat parce qu'un
    // évaluateur sur trois a dit NO GO serait brutal ; le passer en GO en
    // ignorant ce NO GO serait malhonnête. L'arbitrage est humain.
    immersion_rappel($cand, 'Immersion — avis divergents, arbitrage à rendre', 1);
    $err = null;
    if (smtp_configured()) {
        $lignes = [];
        foreach ($evals as $e) $lignes[] = '· ' . $e['host_name'] . ' : ' . ($e['decision'] === 'GO' ? 'GO' : 'NO GO') . ' (' . (int) $e['score'] . '/50)';
        smtp_send(
            immersion_responsable(),
            "[Immersion] $cand — avis divergents, arbitrage nécessaire",
            "Les accompagnants de la journée du $jour ne sont pas d'accord :\n\n" . implode("\n", $lignes)
            . "\n\nRien n'a été décidé automatiquement : ni statut, ni clôture. À vous de trancher.",
            $err
        );
    }
}

/**
 * Les fiches d'immersion qu'on attend encore.
 *
 * Le document métier demande deux relances INTERNES : à J+1 l'accompagnant
 * qui n'a pas rendu, à J+3 le responsable recrutement. Rien ne part au
 * candidat — la règle « aucune relance automatique » du projet vise les
 * messages au candidat, et elle reste entière ici.
 *
 * Idempotent par construction : chaque envoi laisse sa trace dans
 * crm_settings (immersion_relance_<id>_<palier>), donc une exécution du cron
 * deux fois dans la journée n'écrit pas deux fois. C'est ce qui autorise à
 * l'appeler aussi souvent qu'on veut.
 *
 * @return array{j1:int,j3:int} le nombre de relances réellement envoyées.
 */
function immersion_relances(): array
{
    $faits = ['j1' => 0, 'j3' => 0];
    // Comme les leads : les paliers sont en jours, une passe quotidienne
    // suffit. Sans ce garde-fou, un cron aux cinq minutes relit toutes les
    // évaluations en attente 288 fois par jour pour ne rien faire.
    if (setting('immersion_last_run') === date('Y-m-d')) return ['skipped' => 'already_ran'] + $faits;
    ensure_immersion_schema();
    try {
        // Les évaluations non rendues d'une journée déjà passée, avec l'âge
        // de cette journée en jours.
        $st = db()->query(
            "SELECT e.id, e.host_name, e.host_email, d.candidate, d.day_date, d.spot_label,
                    DATEDIFF(CURDATE(), d.day_date) AS age
               FROM crm_immersion_evals e
               JOIN crm_immersion_days d ON d.id = e.day_id
              WHERE e.submitted_at IS NULL
                AND d.day_date < CURDATE()
                AND DATEDIFF(CURDATE(), d.day_date) <= 30"
        );
        foreach ($st->fetchAll() ?: [] as $r) {
            $age = (int) $r['age'];
            $id = (int) $r['id'];
            $jour = date('d/m/Y', strtotime((string) $r['day_date']));
            if ($age >= 1 && !immersion_relance_faite($id, 'j1')) {
                // D'abord l'accompagnant : c'est lui qui a la fiche en main.
                $err = null;
                if (smtp_configured() && filter_var((string) $r['host_email'], FILTER_VALIDATE_EMAIL)) {
                    smtp_send(
                        (string) $r['host_email'],
                        "Rappel — évaluation d'immersion de {$r['candidate']}",
                        "Bonjour {$r['host_name']},\n\n"
                        . "Votre évaluation de la journée d'immersion du $jour avec {$r['candidate']} "
                        . "n'a pas encore été enregistrée.\n\n"
                        . "Le lien vous a été envoyé le jour même ; si vous ne le retrouvez pas, "
                        . "demandez-en un nouveau au responsable recrutement.\n\n"
                        . "L'Atelier By — recrutement franchisés",
                        $err
                    );
                }
                immersion_relance_marquer($id, 'j1');
                $faits['j1']++;
            }
            if ($age >= 3 && !immersion_relance_faite($id, 'j3')) {
                // Puis le responsable : à J+3, ce n'est plus un oubli, c'est
                // un dossier qui attend.
                $err = null;
                if (smtp_configured()) {
                    smtp_send(
                        immersion_responsable(),
                        "[Immersion] Fiche toujours attendue — {$r['candidate']}",
                        "L'évaluation de la journée du $jour"
                        . ($r['spot_label'] ? " ({$r['spot_label']})" : '')
                        . " n'a toujours pas été rendue par {$r['host_name']} ({$r['host_email']}).\n\n"
                        . "Le candidat {$r['candidate']} attend : tant que toutes les fiches ne sont pas rendues, "
                        . "aucune décision n'est prise sur cette journée.\n\n"
                        . "Vous pouvez renvoyer le lien depuis sa fiche, onglet Immersion.",
                        $err
                    );
                }
                immersion_rappel((string) $r['candidate'], 'Immersion — fiche non rendue par ' . $r['host_name'], 1);
                immersion_relance_marquer($id, 'j3');
                $faits['j3']++;
            }
        }
    } catch (Throwable $e) { error_log('immersion_relances: ' . $e->getMessage()); }
    try { setting_put('immersion_last_run', date('Y-m-d')); } catch (Throwable $e) { /* sans gravité */ }
    return $faits;
}

function immersion_relance_faite(int $evalId, string $palier): bool
{
    return setting("immersion_relance_{$evalId}_{$palier}") !== null;
}

function immersion_relance_marquer(int $evalId, string $palier): void
{
    try { setting_put("immersion_relance_{$evalId}_{$palier}", date('Y-m-d H:i:s')); } catch (Throwable $e) { /* sans gravité */ }
}

/**
 * Émet le lien nominatif d'un accompagnant et le lui envoie.
 * Renvoyable : on régénère un jeton et on renvoie le message.
 */
function immersion_envoyer_lien(int $evalId): bool
{
    ensure_immersion_schema();
    $st = db()->prepare('SELECT e.*, d.candidate, d.day_date, d.spot_label
                           FROM crm_immersion_evals e
                           JOIN crm_immersion_days d ON d.id = e.day_id
                          WHERE e.id = ? LIMIT 1');
    $st->execute([$evalId]);
    $r = $st->fetch();
    if (!$r) return false;
    if (!filter_var((string) $r['host_email'], FILTER_VALIDATE_EMAIL)) return false;
    $tok = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    db()->prepare('UPDATE crm_immersion_evals SET token_hash = ?, expires_at = (NOW() + INTERVAL 30 DAY), sent_at = NOW() WHERE id = ?')
        ->execute([immersion_token_hash($tok), $evalId]);
    $lien = rtrim(mail_base_url(), '/') . '/crm/#immersion=' . $tok;
    $jour = date('d/m/Y', strtotime((string) $r['day_date']));
    $corps = "Bonjour {$r['host_name']},\n\n"
        . "Vous accompagnez {$r['candidate']} en immersion le $jour"
        . ($r['spot_label'] ? " à {$r['spot_label']}" : '') . ".\n\n"
        . "Merci de remplir votre évaluation le jour même, à partir de ce lien personnel :\n$lien\n\n"
        . "Cinq questions notées de 1 à 10, une décision GO / NO GO et une justification de trois lignes. "
        . "Notez ce que vous avez vu, pas ce que le candidat promet.\n\n"
        . "Ce document reste interne : il ne part jamais au candidat.\n\n"
        . "L'Atelier By — recrutement franchisés";
    $err = null;
    if (!smtp_configured()) return false;
    return smtp_send((string) $r['host_email'], "Évaluation d'immersion — {$r['candidate']}, le $jour", $corps, $err, [], mail_html_for($corps));
}

function form_token_hash(string $t): string
{
    return hash('sha256', 'form:' . trim($t));
}

/** Points d'un champ : { option => points }. Tableau vide si non pondéré. */
function form_field_points(array $r): array
{
    $p = ($r['points'] ?? null) !== null && $r['points'] !== '' ? json_decode((string) $r['points'], true) : null;
    if (!is_array($p)) return [];
    $out = [];
    foreach ($p as $k => $v) $out[(string) $k] = (int) $v;
    return $out;
}

/**
 * Score d'un jeu de réponses, et classement qui en découle.
 *
 * Appelée par les DEUX chemins de premier contact — la page publique et la
 * saisie par le consultant au téléphone. Un même questionnaire ne peut pas
 * valoir un score ici et rien là : le classement dépendrait alors du canal
 * emprunté, pas des réponses données.
 *
 * `$values` : { id du champ => réponse (options séparées par ' · ') }.
 * `$name` vide : le nom est retrouvé depuis la fiche via l'e-mail.
 * Renvoie ['score', 'tier', 'applied', 'detail'].
 */
/**
 * Dépouillement d'un jeu de réponses : le score et le détail ligne à ligne.
 *
 * Séparé de form_score_apply() parce qu'on veut le MÊME calcul sans effets de
 * bord — l'écran de classement relit le score d'un contact déjà répondu, il ne
 * doit ni le reclasser, ni créer un rappel, ni réécrire une note.
 *
 * `max` : le meilleur choix possible de la question. Sans lui, « +10 » ne dit
 * pas si la réponse était la bonne ou la moins mauvaise.
 */
function form_score_lines(array $def, array $values): array
{
    $score = 0;
    $max = 0;
    $detail = [];
    foreach ($def['fields'] as $f) {
        $pts = is_array($f['points'] ?? null) ? $f['points'] : [];
        if (!$pts || !form_field_scorable((string) $f['ftype'])) continue;
        $best = max(array_map('intval', array_values($pts)));
        $raw = (string) ($values[(int) $f['id']] ?? '');
        if ($raw === '') continue;
        $max += $best;
        foreach (array_map('trim', explode(' · ', $raw)) as $answer) {
            if ($answer === '' || !array_key_exists($answer, $pts)) continue;
            $score += (int) $pts[$answer];
            $detail[] = ['label' => (string) $f['label'], 'answer' => $answer, 'points' => (int) $pts[$answer], 'max' => $best];
        }
    }
    return ['score' => $score, 'max' => $max, 'detail' => $detail];
}

/** Palier correspondant à un score (le premier seuil atteint, du haut vers le bas). */
function form_score_tier(int $score): string
{
    foreach (priority_tiers() as $tier) {
        if ($score >= (int) $tier['minScore']) return (string) $tier['code'];
    }
    return '';
}

/**
 * Le premier moment où le candidat se dit joignable (question
 * « Disponibilités »), null s'il n'en a pas donné.
 */
function form_dispo_du_jeu(array $def, array $values): ?array
{
    foreach ($def['fields'] as $f) {
        if (($f['ftype'] ?? '') !== 'dispo') continue;
        $r = form_dispo_resume((string) ($values[(int) $f['id']] ?? ''));
        if ($r) return $r;
    }
    return null;
}

/**
 * La dernière activité du dossier = l'heure de SA réponse, pas celle où le CRM
 * l'a relue : la file se vide à la lecture d'état suivante, parfois des heures
 * plus tard, et le badge « 📝 Nouveau » (réponse ≥ dernière activité) se
 * serait éteint tout seul.
 */
function form_activite_reponse(int $formId, string $email): void
{
    try {
        db()->prepare('UPDATE crm_candidates SET last_activity_at = GREATEST(COALESCE(last_activity_at, \'1970-01-01\'),
                         COALESCE((SELECT MAX(submitted_at) FROM crm_form_answers WHERE form_id = ? AND email = ?), NOW()))
                        WHERE email = ?')->execute([$formId, $email, $email]);
    } catch (Throwable $e) { /* sans gravité : le dossier garde sa date */ }
}

/**
 * Rappel « 📞 Appeler » au premier moment où le candidat se dit joignable
 * (client, oct. 2026 : « poser tout seul un rappel au premier moment
 * choisi »). Le jour venu, le dossier remonte dans Parcours → « À traiter ».
 * Un seul rappel ouvert par candidat (reminders_supersede) ; la même réponse
 * relue ne l'empile pas.
 */
function form_rappel_dispo(array $dispo, string $email, string $name, int $formId, ?string $prio = null): void
{
    try {
        if ($name === '' || $prio === null) {
            $q = db()->prepare('SELECT name, priority FROM crm_candidates WHERE email = ? ORDER BY id DESC LIMIT 1');
            $q->execute([$email]);
            $row = $q->fetch() ?: [];
            if ($name === '') $name = (string) ($row['name'] ?? '');
            if ($prio === null) $prio = (string) ($row['priority'] ?? '');
        }
        if ($name === '') return;                        // pas de fiche : personne à rappeler
        ensure_reminders_schema();
        $motif = mb_substr('📞 Appeler — joignable ' . $dispo['resume'], 0, 160);
        $st = db()->prepare("SELECT id FROM crm_reminders WHERE candidate = ? AND status = 'ouvert' AND due_at = ? AND reason = ? LIMIT 1");
        $st->execute([$name, $dispo['debut'], $motif]);
        if (!$st->fetch()) {
            db()->prepare('INSERT INTO crm_reminders (candidate, due_at, reason, priority, zone, created_by) VALUES (?,?,?,?,?,?)')
                ->execute([$name, $dispo['debut'], $motif, (string) $prio, candidate_zone($name), 'Questionnaire']);
            reminders_supersede($name, (int) db()->lastInsertId());
            reminders_gcal_sync();
        }
        form_activite_reponse($formId, $email);
        crm_bump_state_rev();
    } catch (Throwable $e) { error_log('form_rappel_dispo: ' . $e->getMessage()); }
}

function form_score_apply(array $def, array $values, string $email, string $name = '', string $source = 'Questionnaire'): array
{
    $lines = form_score_lines($def, $values);
    $score = (int) $lines['score'];
    $detail = $lines['detail'];
    $dispo = form_dispo_du_jeu($def, $values);
    // Aucune question pondérée : il n'y a pas de score, donc rien à classer —
    // et surtout pas un « 0 » qui rangerait le candidat en D. Le rappel du
    // moment choisi, lui, part quand même.
    if (!$detail) {
        if ($dispo) form_rappel_dispo($dispo, $email, $name, (int) $def['id']);
        return ['score' => 0, 'tier' => '', 'applied' => false, 'detail' => []];
    }

    $code = form_score_tier($score);
    $current = '';
    try {
        ensure_crm_marketing_schema();
        $q = db()->prepare('SELECT name, priority FROM crm_candidates WHERE email = ? ORDER BY id DESC LIMIT 1');
        $q->execute([$email]);
        $row = $q->fetch() ?: [];
        $current = (string) ($row['priority'] ?? '');
        // Saisie par le consultant : seul l'e-mail est connu, le nom se lit
        // sur la fiche — sans lui, ni relance ni trace rattachable.
        if ($name === '') $name = (string) ($row['name'] ?? '');
    } catch (Throwable $e) { /* colonne absente : pas de classement */ }

    // Le score REMPLIT un vide, il ne corrige pas un jugement humain : il ne
    // classe tout seul que si personne ne l'a fait (décision client).
    $applied = false;
    if ($code !== '' && $current === '' && $name !== '') {
        try {
            db()->prepare('UPDATE crm_candidates SET priority = ? WHERE email = ?')->execute([$code, $email]);
            // Pas de rappel ici : la ligne d'agenda du questionnaire est posée
            // juste après, pour tout le monde — en créer un second ferait
            // doublon dans la file du jour.
            crm_bump_state_rev();
            $applied = true;
        } catch (Throwable $e) { /* classement impossible : la suggestion reste */ }
    }
    // Un questionnaire qui revient est un signal, pas une archive : il pose une
    // ligne dans l'agenda pour que quelqu'un rappelle. Le classement automatique
    // n'a lieu que si personne n'avait tranché — sans cette ligne, un candidat
    // déjà classé répondait dans le vide. Le délai du palier s'applique quand il
    // y en a un, sinon la ligne est pour aujourd'hui.
    if ($name !== '' && $dispo) {
        // Il a dit quand l'appeler : le rappel se pose à ce moment-là, pas au
        // délai du palier.
        form_rappel_dispo($dispo, $email, $name, (int) $def['id'], $code !== '' ? $code : $current);
    } elseif ($name !== '') {
        try {
            ensure_reminders_schema();
            $motif = 'Questionnaire « ' . mb_substr((string) $def['name'], 0, 80) . ' » reçu — à rappeler';
            $prio = $code !== '' ? $code : $current;
            $due = priority_due_at($prio) ?: new DateTime('now', new DateTimeZone('Europe/Brussels'));
            $u2 = crm_current_user();
            db()->prepare('INSERT INTO crm_reminders (candidate, due_at, reason, priority, zone, created_by) VALUES (?,?,?,?,?,?)')
                ->execute([$name, $due->format('Y-m-d H:i:s'), mb_substr($motif, 0, 160), $prio,
                           candidate_zone($name), mb_substr((string) ($u2['name'] ?? 'Questionnaire'), 0, 160)]);
            reminders_supersede($name, (int) db()->lastInsertId());
            // Le contact remonte en tête de liste : sa dernière activité, c'est
            // sa réponse, pas notre dernier envoi.
            form_activite_reponse((int) $def['id'], $email);
            crm_bump_state_rev();
            reminders_gcal_sync();
        } catch (Throwable $e) { /* agenda indisponible : la réponse est enregistrée */ }
    }
    // Trace lisible sur la fiche : un classement dont on ne voit pas le calcul
    // n'est ni discutable ni corrigeable.
    $lines = array_map(fn ($d) => '• ' . $d['label'] . ' → ' . $d['answer'] . ' (' . ($d['points'] >= 0 ? '+' : '') . $d['points'] . ')', $detail);
    try {
        msg_create([
            'prospect' => $name !== '' ? $name : null, 'direction' => 'entrant', 'channel' => 'note',
            'subject' => 'Questionnaire « ' . $def['name'] . ' » — score ' . $score . ($code !== '' ? ' → palier ' . $code : ''),
            'body' => implode("\n", $lines) . "\n\nTotal : " . $score
                . ($applied ? "\nClassement appliqué automatiquement (candidat non classé)."
                    : ($current !== '' ? "\nCandidat déjà classé " . $current . " — aucun changement, à arbitrer." : '')),
            'tags' => ['Questionnaire', 'Score'],
        ], $source);
    } catch (Throwable $e) { /* journal indisponible : le score reste calculé */ }
    audit_log('form_scored', 'candidate', $email, ['form' => (int) $def['id'], 'score' => $score, 'tier' => $code, 'applied' => $applied, 'source' => $source]);
    return ['score' => $score, 'tier' => $code, 'applied' => $applied, 'detail' => $detail];
}

/** Types de champs dont une réponse peut valoir des points. */
function form_field_scorable(string $ftype): bool
{
    return in_array($ftype, ['choice', 'multi', 'bool'], true);
}

/** Une ligne de crm_form_fields → objet destiné au navigateur. */
function form_field_row(array $r): array
{
    $opt = $r['options'] !== null && $r['options'] !== '' ? json_decode((string) $r['options'], true) : null;
    return [
        'id'       => (int) $r['id'],
        'position' => (int) $r['position'],
        'label'    => (string) $r['label'],
        'ftype'    => in_array($r['ftype'], FORM_FIELD_TYPES, true) ? (string) $r['ftype'] : 'text',
        'options'  => is_array($opt) ? array_values(array_map('strval', $opt)) : [],
        'required' => (int) $r['required'] === 1,
        'help'     => (string) $r['help'],
        'points'   => form_field_points($r),
    ];
}

/** Formulaires + leurs questions, dans l'ordre. */
function forms_all(bool $withArchived = false): array
{
    ensure_forms_schema();
    $sql = 'SELECT * FROM crm_forms' . ($withArchived ? '' : ' WHERE archived = 0') . ' ORDER BY position, id';
    $forms = [];
    $byId = [];
    foreach (db()->query($sql)->fetchAll() as $r) {
        $id = (int) $r['id'];
        $forms[$id] = [
            'id' => $id, 'position' => (int) $r['position'], 'name' => (string) $r['name'],
            'intro' => (string) $r['intro'], 'archived' => (int) $r['archived'] === 1,
            'createdBy' => (string) $r['created_by'], 'createdAt' => (string) $r['created_at'],
            'fields' => [],
        ];
        $byId[$id] = true;
    }
    if ($forms) {
        $ids = implode(',', array_map('intval', array_keys($forms)));
        foreach (db()->query("SELECT * FROM crm_form_fields WHERE form_id IN ($ids) ORDER BY position, id")->fetchAll() as $f) {
            $forms[(int) $f['form_id']]['fields'][] = form_field_row($f);
        }
    }
    return array_values($forms);
}

/** Remplace en bloc les questions d'un formulaire (même logique que les étapes). */
function form_replace_fields(int $formId, array $fields): void
{
    db()->prepare('DELETE FROM crm_form_fields WHERE form_id = ?')->execute([$formId]);
    $ins = db()->prepare('INSERT INTO crm_form_fields (form_id, position, label, ftype, options, required, help, points) VALUES (?,?,?,?,?,?,?,?)');
    $pos = 0;
    foreach ($fields as $f) {
        if (!is_array($f)) continue;
        $label = mb_substr(trim((string) ($f['label'] ?? '')), 0, 255);
        if ($label === '') continue;                       // une question sans intitulé n'existe pas
        $type = in_array($f['ftype'] ?? '', FORM_FIELD_TYPES, true) ? (string) $f['ftype'] : 'text';
        $opts = [];
        // « Disponibilités » : ses options sont les moments proposés pour chaque jour.
        if (in_array($type, ['choice', 'multi', 'dispo'], true) && isset($f['options']) && is_array($f['options'])) {
            foreach ($f['options'] as $o) {
                $o = mb_substr(trim((string) $o), 0, 160);
                if ($o !== '' && !in_array($o, $opts, true)) $opts[] = $o;
            }
        }
        // Pondération : on ne retient que les options RÉELLEMENT proposées —
        // un poids orphelin (option renommée depuis) fausserait le total maximum
        // sans jamais pouvoir être obtenu.
        $pts = [];
        if (form_field_scorable($type) && isset($f['points']) && is_array($f['points'])) {
            $allowed = $type === 'bool' ? ['Oui', 'Non'] : $opts;
            foreach ($f['points'] as $k => $v) {
                $k = (string) $k;
                if (in_array($k, $allowed, true)) $pts[$k] = max(-999, min(999, (int) $v));
            }
        }
        $ins->execute([
            $formId, $pos++, $label, $type,
            $opts ? json_encode($opts, JSON_UNESCAPED_UNICODE) : null,
            // Un titre de section n'attend aucune réponse : jamais obligatoire.
            !empty($f['required']) && $type !== 'section' ? 1 : 0,
            mb_substr(trim((string) ($f['help'] ?? '')), 0, 255),
            $pts ? json_encode($pts, JSON_UNESCAPED_UNICODE) : null,
        ]);
    }
}



/* ---- Accès à l'espace candidat depuis le CRM ------------------------------
 * Un candidat encodé à la main n'a pas encore de compte portail : il est créé
 * au moment où le consultant compose l'e-mail d'accueil, pas avant. On évite
 * ainsi un espace ouvert dont personne ne connaîtrait le mot de passe.
 * Le mot de passe en clair n'est jamais stocké : il est tiré au sort ici,
 * renvoyé une seule fois au navigateur pour remplir la variable {mdp}, et
 * seule son empreinte bcrypt reste en base. */
function crm_temp_password(): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';   // sans O/0/I/1
    $out = '';
    for ($i = 0; $i < 10; $i++) $out .= $alphabet[random_int(0, 31)];
    return $out;
}

/**
 * Empreinte d'un jeton de lien direct — DOIT rester identique à cd_link_hash()
 * de app/api/index.php : le CRM écrit le jeton, le portail le vérifie.
 */
function crm_link_hash(string $token): string
{
    return hash('sha256', 'link:' . trim($token));
}

/** Table des jetons du portail — créée ici si le portail n'a pas encore tourné. */
function crm_ensure_portal_resets(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        db()->exec('CREATE TABLE IF NOT EXISTS cd_password_resets (
               id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
               candidate_id INT UNSIGNED NOT NULL,
               code_hash    CHAR(64)     NOT NULL,
               expires_at   DATETIME     NOT NULL,
               used_at      DATETIME     NULL,
               attempts     TINYINT UNSIGNED NOT NULL DEFAULT 0,
               request_ip   VARCHAR(45)  NULL,
               created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
               KEY idx_cand (candidate_id),
               KEY idx_code (code_hash)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    } catch (Throwable $e) { /* déjà créée / droits : sans gravité */ }
    try {
        $has = db()->query("SHOW COLUMNS FROM cd_password_resets LIKE 'kind'")->fetch();
        if (!$has) db()->exec("ALTER TABLE cd_password_resets ADD COLUMN kind VARCHAR(8) NOT NULL DEFAULT 'code'");
    } catch (Throwable $e) { /* colonne déjà là : sans gravité */ }
}

/** URL publique de l'espace candidat (réglage partagé avec la page franchise). */
function crm_portal_url(): string
{
    $v = setting('portal_url');
    if ($v !== null && trim($v) !== '') return trim($v);
    $v = setting('site_url');
    if ($v !== null && trim($v) !== '') return rtrim(trim($v), '/') . '/espace-candidat/';
    // Dernier recours : déduite de la requête. Un chemin relatif ne veut rien
    // dire dans un e-mail — l'adresse doit toujours être complète.
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    if ($host === '') return '/espace-candidat/';
    return ($https ? 'https' : 'http') . '://' . $host . '/espace-candidat/';
}



/* ---- Réinitialisation de mot de passe consultant (crm_password_resets) ----
 * Auparavant, /reset-password acceptait n'importe quel e-mail sans preuve :
 * connaître l'adresse d'un consultant suffisait à prendre son compte. On passe
 * par un code à usage unique envoyé sur la boîte du consultant lui-même.
 * Un code sans lien (plutôt qu'une URL) évite qu'un en-tête Host falsifié
 * détourne le jeton vers un autre domaine. */
function ensure_password_reset_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        db()->exec(
            'CREATE TABLE IF NOT EXISTS crm_password_resets (
               id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
               user_id      INT UNSIGNED NOT NULL,
               code_hash    CHAR(64)     NOT NULL,
               expires_at   DATETIME     NOT NULL,
               used_at      DATETIME     NULL,
               attempts     TINYINT UNSIGNED NOT NULL DEFAULT 0,
               request_ip   VARCHAR(45)  NULL,
               created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
               KEY idx_user (user_id),
               KEY idx_code (code_hash)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
    } catch (Throwable $e) { /* la route renverra une erreur explicite */ }
    // Le journal d'accès doit pouvoir noter la demande et l'échec de code :
    // sans ces valeurs, l'ENUM refuse la ligne et la trace se perd.
    try {
        $col = db()->query("SHOW COLUMNS FROM crm_login_log LIKE 'event'")->fetch();
        if ($col && strpos((string) ($col['Type'] ?? ''), 'reset_requested') === false) {
            db()->exec("ALTER TABLE crm_login_log MODIFY COLUMN event ENUM('success','failure','logout','reset','reset_requested','reset_failure') NOT NULL");
        }
    } catch (Throwable $e) { /* trace best-effort, jamais bloquante */ }
}

/** Code lisible à recopier : 8 caractères, sans O/0/I/1 pour éviter les confusions. */
function crm_reset_code(): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';   // 32 signes → 40 bits
    $out = '';
    for ($i = 0; $i < 8; $i++) $out .= $alphabet[random_int(0, 31)];
    return $out;
}

function crm_reset_hash(string $code): string
{
    return hash('sha256', strtoupper(trim($code)));
}



/** Stop the request with 401 unless a still-active consultant is signed in. */
function require_crm_auth(): void
{
    if (!crm_authenticated() || !crm_current_user()) out(['error' => 'unauthenticated'], 401);
}

/** Stop the request with 403 unless the connected consultant is an administrator. */
function require_crm_admin(): void
{
    $u = crm_current_user();
    if (!$u || ($u['role'] ?? '') !== 'admin') out(['error' => 'forbidden'], 403);
}

/* ---- Journal de traçabilité (crm_audit_log) — Module #12 ----
 * Chaque action du CRM est associée au consultant réellement connecté
 * (auteur, e-mail, id), avec la date/heure et l'identifiant de session.
 * Exploité par le back office (onglet Consultants → Journal). Best-effort :
 * l'audit n'interrompt jamais une requête. La table se crée au 1er appel. */
function ensure_audit_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        db()->exec('CREATE TABLE IF NOT EXISTS crm_audit_log (
            id          BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            user_id     INT UNSIGNED NULL,
            user_name   VARCHAR(160) NOT NULL DEFAULT \'\',
            user_email  VARCHAR(190) NOT NULL DEFAULT \'\',
            session_id  VARCHAR(64)  NOT NULL DEFAULT \'\',
            action      VARCHAR(64)  NOT NULL,
            entity_type VARCHAR(48)  NOT NULL DEFAULT \'\',
            entity_ref  VARCHAR(190) NOT NULL DEFAULT \'\',
            detail      TEXT NULL,
            ip          VARCHAR(45)  NULL,
            created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_audit_user (user_id),
            INDEX idx_audit_created (created_at),
            INDEX idx_audit_entity (entity_type, entity_ref),
            INDEX idx_audit_action (action)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    } catch (Throwable $e) { /* déjà créée / droits : sans gravité */ }
}

/**
 * Trace une action au journal. $detail peut être un tableau (encodé en JSON) ou
 * une chaîne. L'auteur = consultant connecté ; permet à la marque d'utiliser une
 * adresse d'envoi générique (franchise@atelierby.be) tout en sachant QUI a agi.
 */
function audit_log(string $action, string $entityType = '', string $entityRef = '', $detail = null, ?array $actor = null): void
{
    try {
        ensure_audit_schema();
        $u = $actor ?? crm_current_user();
        $det = is_array($detail) ? json_encode($detail, JSON_UNESCAPED_UNICODE) : ($detail !== null && $detail !== '' ? (string) $detail : null);
        db()->prepare('INSERT INTO crm_audit_log (user_id,user_name,user_email,session_id,action,entity_type,entity_ref,detail,ip) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute([
                $u ? (int) $u['id'] : null,
                mb_substr((string) ($u['name'] ?? ''), 0, 160),
                mb_substr((string) ($u['email'] ?? ''), 0, 190),
                mb_substr((string) session_id(), 0, 64),
                mb_substr($action, 0, 64),
                mb_substr($entityType, 0, 48),
                mb_substr($entityRef, 0, 190),
                $det !== null ? mb_substr($det, 0, 4000) : null,
                $_SERVER['REMOTE_ADDR'] ?? null,
            ]);
    } catch (Throwable $e) { /* l'audit ne bloque jamais la requête */ }
}

/* ---- Micro-modules attachés aux étapes (Module #5) ----
 * Une étape du parcours peut porter des micro-modules (documents, questionnaire,
 * validation, tâches, investissement, formation…). Ce socle stocke l'attache et
 * la configuration ; chaque micro-module fait l'objet d'un développement propre
 * qui lira sa `config` (JSON). Étape déclenchée → micro-module disponible. */
function ensure_stage_modules_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        db()->exec('CREATE TABLE IF NOT EXISTS crm_stage_modules (
            id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            stage_idx  INT UNSIGNED NOT NULL,
            position   INT UNSIGNED NOT NULL DEFAULT 0,
            module_key VARCHAR(48)  NOT NULL,
            title      VARCHAR(160) NOT NULL,
            subtitle   VARCHAR(255) NULL,
            config     TEXT NULL,
            required   TINYINT(1) NOT NULL DEFAULT 0,
            enabled    TINYINT(1) NOT NULL DEFAULT 1,
            created_by VARCHAR(160) NOT NULL DEFAULT \'\',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_crm_stage_modules_stage (stage_idx, position)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    } catch (Throwable $e) { /* déjà créée / droits : sans gravité */ }
}

/** Types de micro-modules reconnus (le socle ; chacun sera développé à part). */
const STAGE_MODULE_KEYS = ['documents', 'questionnaire', 'validation', 'taches', 'investissement', 'formation', 'autre'];

/** Ligne de micro-module normalisée pour le front. */
function stage_module_row(array $r): array
{
    $cfg = null;
    if (!empty($r['config'])) { $d = json_decode((string) $r['config'], true); $cfg = is_array($d) ? $d : null; }
    return [
        'id'        => (int) $r['id'],
        'stageIdx'  => (int) $r['stage_idx'],
        'position'  => (int) $r['position'],
        'moduleKey' => (string) $r['module_key'],
        'title'     => (string) $r['title'],
        'subtitle'  => (string) ($r['subtitle'] ?? ''),
        'config'    => $cfg,
        'required'  => (int) $r['required'] === 1,
        'enabled'   => (int) $r['enabled'] === 1,
    ];
}

/** Ligne consultant normalisée pour le back office (jamais le hash). */
function crm_user_row(array $r): array
{
    return [
        'id'          => (int) $r['id'],
        'email'       => (string) $r['email'],
        'name'        => (string) $r['name'],
        'role'        => (string) $r['role'],
        'active'      => (int) $r['active'] === 1,
        'createdAt'   => (string) ($r['created_at'] ?? ''),
        'lastLoginAt' => $r['last_login_at'] ? (string) $r['last_login_at'] : '',
    ];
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
        'postalCode' => (string) ($r['postal_code'] ?? ''),
        'kind'       => $r['kind'],
        'photo'      => $r['photo'],
        // Études de marché (PDF) attachées à l'emplacement (colonnes auto-créées).
        'marketPre'  => $r['market_pre_file'] ?? null,
        'marketFull' => $r['market_full_file'] ?? null,
        'archived'   => (int) $r['archived'],
        // Candidat retenu pour cet emplacement (nom relu de sa fiche par opps_all).
        'assignedCandidateId' => isset($r['assigned_candidate_id']) && $r['assigned_candidate_id'] !== null ? (int) $r['assigned_candidate_id'] : null,
        'assignedName' => (string) ($r['assigned_name'] ?? ''),
        'assignedAt' => (string) ($r['assigned_at'] ?? ''),
        // proposé dans la liste « Emplacement souhaité » de la page franchise ;
        // ready = false tant que la migration landing-zones.sql n'est pas passée
        'onLanding'  => (bool) ($r['on_landing'] ?? 0),
        'ready'      => array_key_exists('on_landing', $r),
        'lat'        => isset($r['lat']) && $r['lat'] !== null ? (float) $r['lat'] : null,
        'lng'        => isset($r['lng']) && $r['lng'] !== null ? (float) $r['lng'] : null,
        'mapReady'   => array_key_exists('lat', $r),
    ];
}

/** Colonnes des études de marché (PDF) — créées automatiquement au besoin, sur
 *  le modèle « l'API applique le schéma au premier appel » (pas de migration
 *  manuelle requise). Best-effort : l'emplacement fonctionne même sans. */
function opp_ensure_market_columns(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $has = (bool) db()->query("SHOW COLUMNS FROM cd_opportunities LIKE 'market_pre_file'")->fetch();
        if (!$has) {
            db()->exec('ALTER TABLE cd_opportunities ADD COLUMN market_pre_file VARCHAR(255) NULL, ADD COLUMN market_full_file VARCHAR(255) NULL');
        }
        // Code postal de l'emplacement (formulaire Emplacements + carte du portail).
        $has = (bool) db()->query("SHOW COLUMNS FROM cd_opportunities LIKE 'postal_code'")->fetch();
        if (!$has) db()->exec("ALTER TABLE cd_opportunities ADD COLUMN postal_code VARCHAR(12) NOT NULL DEFAULT ''");
        // Candidat retenu : l'emplacement lui est attribué (et archivé : plus
        // proposé à personne). Séparé de `archived` pour distinguer « fermé
        // parce que pris » de « fermé parce que plus disponible ».
        $has = (bool) db()->query("SHOW COLUMNS FROM cd_opportunities LIKE 'assigned_candidate_id'")->fetch();
        if (!$has) db()->exec('ALTER TABLE cd_opportunities ADD COLUMN assigned_candidate_id INT NULL, ADD COLUMN assigned_at DATETIME NULL');
        // Coordonnées (cartes du CRM et de la page franchise) : la migration
        // landing-map.sql n'a pas toujours été passée — sans elles, la carte de
        // « Candidats par emplacement » ne peut rien placer.
        $has = (bool) db()->query("SHOW COLUMNS FROM cd_opportunities LIKE 'lat'")->fetch();
        if (!$has) db()->exec('ALTER TABLE cd_opportunities ADD COLUMN lat DECIMAL(9,6) NULL, ADD COLUMN lng DECIMAL(9,6) NULL');
    } catch (Throwable $e) { /* privilèges/absence : dégradation propre */ }
}

/** Colonne appt_date de crm_stages (date de RDV proposée par étape) — créée
 *  automatiquement au besoin. Best-effort. */
function crm_ensure_stage_appt_date(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $has = (bool) db()->query("SHOW COLUMNS FROM crm_stages LIKE 'appt_date'")->fetch();
        if (!$has) db()->exec('ALTER TABLE crm_stages ADD COLUMN appt_date DATE NULL');
        // Rétro-agenda : durée indicative de l'étape (en jours), réglée dans
        // l'éditeur d'étape et affichée sur le parcours du candidat.
        $has = (bool) db()->query("SHOW COLUMNS FROM crm_stages LIKE 'duration_days'")->fetch();
        if (!$has) db()->exec('ALTER TABLE crm_stages ADD COLUMN duration_days SMALLINT UNSIGNED NULL');
        // Bouton « Remplir le questionnaire » auto dans l'e-mail d'étape (1 = oui).
        $has = (bool) db()->query("SHOW COLUMNS FROM crm_stages LIKE 'form_button'")->fetch();
        if (!$has) db()->exec('ALTER TABLE crm_stages ADD COLUMN form_button TINYINT(1) NOT NULL DEFAULT 1');
        // Pièces jointes de l'e-mail d'étape : trois sources, trois
        // interrupteurs. Défaut 1 partout — c'est ce que faisaient toutes les
        // étapes jusqu'ici, la migration ne doit rien changer aux parcours en
        // cours ; c'est ensuite au client de décocher ce qu'il ne veut plus.
        foreach (['attach_candidate_docs', 'attach_stage_files', 'attach_next_prep'] as $col) {
            $hasA = (bool) db()->query("SHOW COLUMNS FROM crm_stages LIKE '$col'")->fetch();
            if (!$hasA) db()->exec("ALTER TABLE crm_stages ADD COLUMN $col TINYINT(1) NOT NULL DEFAULT 1");
        }
        // Lien de connexion directe dans l'e-mail de l'étape. Défaut 0 : une
        // fonctionnalité qui ouvre une session ne s'active pas toute seule.
        $hasDl = (bool) db()->query("SHOW COLUMNS FROM crm_stages LIKE 'direct_link'")->fetch();
        if (!$hasDl) db()->exec('ALTER TABLE crm_stages ADD COLUMN direct_link TINYINT(1) NOT NULL DEFAULT 0');
        // Canaux prévenant le candidat à la validation. E-mail à 1 par défaut :
        // c'est ce que faisaient toutes les étapes jusqu'ici, la migration ne
        // doit rien changer au parcours en cours. SMS et WhatsApp à 0 — un
        // envoi facturé ne s'active jamais tout seul.
        foreach ([
            'notify_email'    => 'ADD COLUMN notify_email TINYINT(1) NOT NULL DEFAULT 1',
            'notify_sms'      => 'ADD COLUMN notify_sms TINYINT(1) NOT NULL DEFAULT 0',
            'notify_whatsapp' => 'ADD COLUMN notify_whatsapp TINYINT(1) NOT NULL DEFAULT 0',
            'sms_body'        => 'ADD COLUMN sms_body TEXT NULL',
            // Rappel AVANT l'échéance de l'étape (à ne pas confondre avec les
            // relances, qui courent APRÈS un silence). 0 jour = pas de rappel.
            'remind_days'     => 'ADD COLUMN remind_days INT NOT NULL DEFAULT 0',
            'remind_email'    => 'ADD COLUMN remind_email TINYINT(1) NOT NULL DEFAULT 1',
            'remind_sms'      => 'ADD COLUMN remind_sms TINYINT(1) NOT NULL DEFAULT 0',
            'remind_whatsapp' => 'ADD COLUMN remind_whatsapp TINYINT(1) NOT NULL DEFAULT 0',
            'remind_subject'  => 'ADD COLUMN remind_subject VARCHAR(255) NOT NULL DEFAULT \'\'',
            'remind_body'     => 'ADD COLUMN remind_body TEXT NULL',
            // Qui s'en occupe : consultants (crm_users.id, JSON) — par id, pas
            // par nom, pour qu'un renommage ne détache personne de ses étapes.
            'owner_ids'       => 'ADD COLUMN owner_ids VARCHAR(255) NULL',
            // La feuille du parcours : cases à cocher de l'étape (JSON) et
            // délai minimum avant sa validation (le mois légal DIP → signature).
            'jalons'          => 'ADD COLUMN jalons TEXT NULL',
            'delai_min'       => 'ADD COLUMN delai_min SMALLINT NULL',
            'delai_unite'     => "ADD COLUMN delai_unite VARCHAR(6) NOT NULL DEFAULT 'jours'",
            // Le délai court depuis la validation de CETTE étape (position) ;
            // NULL = l'étape précédente. Le mois légal part du DIP, même quand
            // une autre étape (Bail) s'intercale avant la signature.
            'delai_depuis'    => 'ADD COLUMN delai_depuis SMALLINT NULL',
        ] as $col => $ddl) {
            $h = (bool) db()->query("SHOW COLUMNS FROM crm_stages LIKE " . db()->quote($col))->fetch();
            if (!$h) db()->exec("ALTER TABLE crm_stages $ddl");
        }
        // Étape rattachée à une annotation (NULL = note générale du dossier).
        $has = (bool) db()->query("SHOW COLUMNS FROM crm_notes LIKE 'stage_idx'")->fetch();
        if (!$has) db()->exec('ALTER TABLE crm_notes ADD COLUMN stage_idx SMALLINT NULL');
        // Note épinglée (étoile) : sortie du fil d'activité, mise en avant.
        $has = (bool) db()->query("SHOW COLUMNS FROM crm_notes LIKE 'starred'")->fetch();
        if (!$has) db()->exec('ALTER TABLE crm_notes ADD COLUMN starred TINYINT(1) NOT NULL DEFAULT 0');
        // Notes typées (ex. appel téléphonique) : type + sous-type, non destructif.
        $has = (bool) db()->query("SHOW COLUMNS FROM crm_notes LIKE 'note_type'")->fetch();
        if (!$has) db()->exec('ALTER TABLE crm_notes ADD COLUMN note_type VARCHAR(30) NULL');
        $has = (bool) db()->query("SHOW COLUMNS FROM crm_notes LIKE 'note_subtype'")->fetch();
        if (!$has) db()->exec('ALTER TABLE crm_notes ADD COLUMN note_subtype VARCHAR(30) NULL');
    } catch (Throwable $e) { /* dégradation propre */ }
}

/** All opportunities (active AND archived) for the CRM manager. */
function opps_all(): array
{
    opp_ensure_market_columns();
    $rows = db()->query('SELECT o.*, c.name AS assigned_name FROM cd_opportunities o LEFT JOIN crm_candidates c ON c.id = o.assigned_candidate_id ORDER BY o.archived, o.position, o.id')->fetchAll();
    return array_map('opp_row', $rows);
}

/** Retenir un candidat pour un emplacement : l'emplacement est attribué ET
 *  archivé (plus proposé à personne), le candidat y est rattaché (opp_id).
 *  Les autres candidats ne sont pas touchés ici : leur clôture et leur
 *  information passent par les gestes existants (clôture avec motif, lettre
 *  groupée), pour que tout reste tracé aux mêmes endroits. */
function opp_retenir(int $oppId, string $candidateName): array
{
    opp_ensure_market_columns();
    $o = db()->prepare('SELECT * FROM cd_opportunities WHERE id = ?'); $o->execute([$oppId]); $opp = $o->fetch();
    if (!$opp) out(['error' => 'not_found'], 404);
    $c = db()->prepare('SELECT id, name, closed FROM crm_candidates WHERE name = ? ORDER BY id DESC LIMIT 1'); $c->execute([$candidateName]); $cand = $c->fetch();
    if (!$cand) out(['error' => 'candidate_not_found'], 404);
    if ((int) $cand['closed'] === 1) out(['error' => 'candidate_closed', 'message' => 'Ce dossier est arrêté — rouvrez-le avant de le retenir.'], 422);
    if ($opp['assigned_candidate_id'] !== null && (int) $opp['assigned_candidate_id'] !== (int) $cand['id']) {
        out(['error' => 'already_assigned', 'message' => 'Cet emplacement est déjà attribué — libérez-le d’abord.'], 409);
    }
    db()->prepare('UPDATE cd_opportunities SET archived = 1, assigned_candidate_id = ?, assigned_at = NOW() WHERE id = ?')->execute([(int) $cand['id'], $oppId]);
    try { db()->prepare('UPDATE crm_candidates SET opp_id = ? WHERE id = ?')->execute([$oppId, (int) $cand['id']]); } catch (Throwable $e) { /* colonne absente : le libellé zone suffit */ }
    audit_log('opportunity_assigned', 'opportunity', trim($opp['city'] . ' — ' . $opp['spot']), ['candidate' => $cand['name'], 'opp_id' => $oppId]);
    return ['ok' => true, 'candidateId' => (int) $cand['id']];
}

/** Libérer un emplacement attribué : il redevient proposable. Le candidat garde
 *  son rattachement (c'est son historique) ; c'est le consultant qui décide de
 *  la suite de son parcours. */
function opp_liberer(int $oppId): array
{
    opp_ensure_market_columns();
    $o = db()->prepare('SELECT * FROM cd_opportunities WHERE id = ?'); $o->execute([$oppId]); $opp = $o->fetch();
    if (!$opp) out(['error' => 'not_found'], 404);
    db()->prepare('UPDATE cd_opportunities SET archived = 0, assigned_candidate_id = NULL, assigned_at = NULL WHERE id = ?')->execute([$oppId]);
    audit_log('opportunity_released', 'opportunity', trim($opp['city'] . ' — ' . $opp['spot']), ['was' => $opp['assigned_candidate_id']]);
    return ['ok' => true];
}

/** « 15M » → octets (valeurs de php.ini). */
function crm_ini_bytes($v): float
{
    $v = trim((string) $v); if ($v === '') return PHP_INT_MAX;
    $n = (float) $v; $u = strtolower(substr($v, -1));
    return $u === 'g' ? $n * 1073741824 : ($u === 'm' ? $n * 1048576 : ($u === 'k' ? $n * 1024 : $n));
}

/** Store an uploaded market-study PDF (slot = pre|full) and save its web path. */
function opp_market_file(int $id, string $slot): array
{
    opp_ensure_market_columns();
    $col = $slot === 'full' ? 'market_full_file' : 'market_pre_file';
    if (empty($_FILES['file']) || ($_FILES['file']['error'] ?? 1) !== UPLOAD_ERR_OK) {
        // PHP jette un envoi plus gros que post_max_size AVANT nous : $_FILES est
        // vide et l'appelant croyait le fichier parti. On nomme la limite.
        $lim = ini_get('post_max_size') ?: ini_get('upload_max_filesize') ?: '?';
        $err = (int) ($_FILES['file']['error'] ?? 0);
        $trop = ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) || (empty($_FILES) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0);
        out(['error' => $trop ? 'too_large' : 'no_file', 'detail' => $trop ? "Fichier trop volumineux pour le serveur (limite : $lim). Compressez le PDF ou réduisez-le." : 'Aucun fichier reçu.'], $trop ? 413 : 422);
    }
    $f = $_FILES['file'];
    $ext = strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION));
    if ($ext !== 'pdf') out(['error' => 'bad_type', 'detail' => 'PDF uniquement.'], 422);
    $max = min(25 * 1024 * 1024, (int) crm_ini_bytes(ini_get('upload_max_filesize')), (int) crm_ini_bytes(ini_get('post_max_size')));
    if ((int) $f['size'] > $max) out(['error' => 'too_large', 'detail' => 'Fichier trop volumineux (' . round($max / 1048576) . ' Mo max sur ce serveur).'], 422);
    $dir = __DIR__ . '/../uploads/opportunities';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) out(['error' => 'mkdir_failed'], 500);
    $name = $id . '-' . $slot . '-' . bin2hex(random_bytes(4)) . '.pdf';
    if (!move_uploaded_file($f['tmp_name'], "$dir/$name")) out(['error' => 'save_failed'], 500);
    $web = '/crm/uploads/opportunities/' . $name;
    db()->prepare("UPDATE cd_opportunities SET $col = ? WHERE id = ?")->execute([$web, $id]);
    return ['ok' => true, 'file' => $web, 'slot' => $slot];
}

/** Detach a market-study PDF (slot = pre|full) from an opportunity. */
function opp_market_clear(int $id, string $slot): array
{
    opp_ensure_market_columns();
    $col = $slot === 'full' ? 'market_full_file' : 'market_pre_file';
    db()->prepare("UPDATE cd_opportunities SET $col = NULL WHERE id = ?")->execute([$id]);
    return ['ok' => true, 'slot' => $slot];
}

/* ---- Fichiers des projets (« 📁 Fichiers ») — règles partagées : lib/projets.php ---- */

/** Le dossier uploads du CRM (devis, études, photos y vivent déjà). */
function proj_uploads(): string { return (realpath(__DIR__ . '/..') ?: __DIR__ . '/..') . '/uploads'; }

/**
 * Racine où ÉCRIRE un fichier déposé : la privée (hors du site) si on peut la
 * créer, sinon uploads/projets, fermé par .htaccess. Null : aucune n'est inscriptible.
 */
function proj_racine_ecriture(): ?string
{
    [$prive, $secours] = proj_racines(proj_uploads());
    if ((is_dir($prive) || @mkdir($prive, 0770, true)) && is_writable($prive)) return $prive;
    if ((is_dir($secours) || @mkdir($secours, 0770, true)) && is_writable($secours)) {
        if (!is_file("$secours/.htaccess")) @file_put_contents("$secours/.htaccess", "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
        if (!is_file("$secours/index.html")) @file_put_contents("$secours/index.html", '');
        return $secours;
    }
    return null;
}

/** Signature du contenu : un « .pdf » renommé ne doit pas passer pour un PDF. Vide = accepté. */
function proj_contenu_suspect(string $abs, string $ext): string
{
    $h = (string) @file_get_contents($abs, false, null, 0, 16);
    $ok = [
        'pdf' => strncmp($h, '%PDF-', 5) === 0,
        'jpg' => strncmp($h, "\xFF\xD8\xFF", 3) === 0, 'jpeg' => strncmp($h, "\xFF\xD8\xFF", 3) === 0,
        'png' => strncmp($h, "\x89PNG", 4) === 0, 'gif' => strncmp($h, 'GIF8', 4) === 0,
        'webp' => substr($h, 0, 4) === 'RIFF' && substr($h, 8, 4) === 'WEBP',
    ];
    foreach (['xlsx', 'xlsm', 'docx', 'pptx', 'ods', 'odt', 'odp', 'zip'] as $z) $ok[$z] = strncmp($h, "PK\x03\x04", 4) === 0;
    foreach (['xls', 'doc', 'ppt'] as $o) $ok[$o] = strncmp($h, "\xD0\xCF\x11\xE0", 4) === 0;
    if (!array_key_exists($ext, $ok)) return '';
    return $ok[$ext] ? '' : "Le contenu ne correspond pas à un fichier .$ext.";
}

/** Fichiers d'un projet pour l'écran (sans le chemin disque). */
function proj_liste_ecran(int $oppId): array
{
    return array_map(function ($e) {
        $e['manquant'] = $e['_disque'] === null;
        unset($e['_disque']);
        return $e;
    }, proj_entrees(db(), $oppId, proj_uploads()));
}

/** Après un envoi : date de l'envoi, et un fichier resté « équipe » s'ouvre aux candidats (un plan : après signature). */
function proj_marquer_envoye(string $ref, string $dossier, string $visible): void
{
    $vis = $visible === 'equipe' ? ($dossier === 'plans' ? 'signature' : 'candidats') : $visible;
    try {
        if (preg_match('/^pf:(\d+)$/', $ref, $m)) {
            db()->prepare('UPDATE crm_proj_files SET envoye_le = NOW(), visible = ? WHERE id = ?')->execute([$vis, (int) $m[1]]);
        } else {
            db()->prepare('INSERT INTO crm_proj_meta (ref, visible, envoye_le) VALUES (?, ?, NOW()) ON DUPLICATE KEY UPDATE visible = VALUES(visible), envoye_le = NOW()')->execute([$ref, $vis]);
        }
    } catch (Throwable $e) {}
}

/** La colonne on_landing existe-t-elle ? (migration landing-zones.sql passée) */
function opp_has_landing_flag(): bool
{
    static $has = null;
    if ($has === null) {
        try {
            $has = (bool) db()->query("SHOW COLUMNS FROM cd_opportunities LIKE 'on_landing'")->fetch();
        } catch (Throwable $e) {
            $has = false;
        }
    }
    return $has;
}

/** Les colonnes lat/lng existent-elles ? (migration landing-map.sql passée) */
function opp_has_map_columns(): bool
{
    opp_ensure_market_columns();                    // les crée au besoin
    static $has = null;
    if ($has === null) {
        try { $has = (bool) db()->query("SHOW COLUMNS FROM cd_opportunities LIKE 'lat'")->fetch(); }
        catch (Throwable $e) { $has = false; }
    }
    return $has;
}

/**
 * Nom d'un emplacement (ville ou adresse) bien écrit — client, oct. 2026 :
 * « retravaille l'orthographe et la mise en forme des noms de localisation,
 * en minuscule avec une majuscule ». Un nom saisi TOUT EN CAPITALES
 * (« VLAAMS BRABANT », « PROVINCE D'ANVERS ») passe en minuscules avec une
 * majuscule à chaque mot, sauf les petits mots qui ne la prennent pas
 * (« Province d'Anvers », « Braine-l'Alleud », « Mont-sur-Marchienne ») ; de
 * même un nom tout en minuscules (« tubize »). Un nom qui mêle les deux a été
 * écrit avec soin : seule sa première lettre est relevée. Puis l'orthographe des provinces (« Vlaams-Brabant »,
 * « Oost-Vlaanderen », « Brabant wallon »…) et de Louvain-la-Neuve.
 */
function opp_nom_propre(string $s): string
{
    $s = trim((string) preg_replace('/\s+/u', ' ', $s));
    if ($s === '') return '';
    // Tout en capitales OU tout en minuscules : remis en forme. Un mélange =
    // écrit avec soin, seule la première lettre est relevée.
    if (!(preg_match('/\p{Ll}/u', $s) && preg_match('/\p{Lu}/u', $s))) {
        $petits = ['de', 'du', 'des', 'la', 'le', 'les', 'd', 'l', 'et', 'en', 'sur', 'sous', 'aux', 'au', 'à', 'lez', 'lès',
                   'van', 'der', 'den', 'het', 'op', 'aan', 'bij', 'ter', 'ten'];
        $morceaux = preg_split('/(\p{L}+)/u', mb_strtolower($s, 'UTF-8'), -1, PREG_SPLIT_DELIM_CAPTURE);
        $premier = true;
        foreach ($morceaux as $i => $m) {
            if ($i % 2 === 0) continue;                       // séparateurs : espaces, tirets, apostrophes
            if ($premier || !in_array($m, $petits, true)) $morceaux[$i] = mb_strtoupper(mb_substr($m, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($m, 1, null, 'UTF-8');
            $premier = false;
        }
        $s = implode('', $morceaux);
    } else {
        $s = mb_strtoupper(mb_substr($s, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($s, 1, null, 'UTF-8');
    }
    $ortho = [
        '/\bvlaams[\s-]+brabant\b/iu' => 'Vlaams-Brabant', '/\bwaals[\s-]+brabant\b/iu' => 'Waals-Brabant',
        '/\boost[\s-]+vlaanderen\b/iu' => 'Oost-Vlaanderen', '/\bwest[\s-]+vlaanderen\b/iu' => 'West-Vlaanderen',
        '/\bflandre[\s-]+orientale\b/iu' => 'Flandre-Orientale', '/\bflandre[\s-]+occidentale\b/iu' => 'Flandre-Occidentale',
        '/\bbrabant[\s-]+wallon\b/iu' => 'Brabant wallon', '/\bbrabant[\s-]+flamand\b/iu' => 'Brabant flamand',
        '/\blouvain[\s-]+la[\s-]+neuve\b/iu' => 'Louvain-la-Neuve',
    ];
    return (string) preg_replace(array_keys($ortho), array_values($ortho), $s);
}

/**
 * Reprise UNE fois des noms existants (drapeau `opp_noms_2026_10`) : chaque
 * emplacement passe par `opp_nom_propre` (ville et adresse). Ce qui portait
 * l'ancien nom suit, sinon le lieu se dédoublait (la clé `lieuDe` d'une fiche
 * sans `opp_id` est son libellé) : le libellé des fiches (`zone`, comparé comme
 * `zoneKey`) et la fiche d'implantation née de l'emplacement (`crm_loc_ville`,
 * « L'Atelier By — <ville> »). Révision avancée sous le verrou de
 * `write_state` : un onglet ouvert recharge au lieu de réécrire les anciens
 * libellés.
 */
function crm_opp_noms_2026_10(): void
{
    try {
        if (setting('opp_noms_2026_10') === '1') return;
        $pdo = db();
        $cle = fn (string $z): string => mb_strtolower((string) preg_replace('/\s*[—–-]\s*$/u', '', trim($z)), 'UTF-8');
        $nom = fn (string $c, string $sp): string => trim($sp) !== '' ? trim($c) . ' — ' . trim($sp) : trim($c);
        $renomme = [];
        foreach ($pdo->query('SELECT id, city, spot FROM cd_opportunities')->fetchAll() as $o) {
            $c = (string) $o['city']; $sp = (string) ($o['spot'] ?? '');
            $c2 = opp_nom_propre($c); $sp2 = opp_nom_propre($sp);
            if ($c2 === trim($c) && $sp2 === trim($sp)) continue;
            $renomme[] = ['id' => (int) $o['id'], 'c' => trim($c), 'sp' => trim($sp), 'c2' => $c2, 'sp2' => $sp2];
        }
        $fiches = 0;
        if ($renomme) {
            $pdo->beginTransaction();
            try {
                $lock = $pdo->prepare('SELECT svalue FROM crm_settings WHERE skey = ? FOR UPDATE');
                $lock->execute(['state_rev']);
                $majOpp = $pdo->prepare('UPDATE cd_opportunities SET city = ?, spot = ? WHERE id = ?');
                $zones = $pdo->query("SELECT id, zone FROM crm_candidates WHERE zone IS NOT NULL AND zone <> ''")->fetchAll();
                $majZone = $pdo->prepare('UPDATE crm_candidates SET zone = ? WHERE id = ?');
                foreach ($renomme as $r) {
                    $majOpp->execute([$r['c2'], $r['sp2'], $r['id']]);
                    // Libellé complet, ou la ville seule (fiches anciennes) : chacun vers sa nouvelle forme.
                    $vers = [$cle($nom($r['c'], $r['sp'])) => $nom($r['c2'], $r['sp2'])];
                    if ($r['sp'] !== '') $vers[$cle($r['c'])] = $r['c2'];
                    foreach ($zones as $k => $z) {
                        $n = $vers[$cle((string) $z['zone'])] ?? null;
                        if ($n === null || $n === (string) $z['zone']) continue;
                        $majZone->execute([$n, (int) $z['id']]);
                        $zones[$k]['zone'] = $n;
                        $fiches++;
                    }
                    try {
                        $pdo->prepare('UPDATE crm_loc SET crm_loc_ville = ? WHERE crm_loc_opp_id = ? AND crm_loc_ville = ?')->execute([$r['c2'], $r['id'], $r['c']]);
                        $pdo->prepare('UPDATE crm_loc SET crm_loc_nom = ? WHERE crm_loc_opp_id = ? AND crm_loc_nom = ?')->execute(["L'Atelier By — " . $r['c2'], $r['id'], "L'Atelier By — " . $r['c']]);
                    } catch (Throwable $e) { /* pas d'implantation : rien à suivre */ }
                }
                $pdo->exec("UPDATE crm_settings SET svalue = CAST(svalue AS UNSIGNED) + 1 WHERE skey = 'state_rev'");
                $pdo->commit();
            } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        }
        $bilan = ['emplacements' => array_map(fn ($r) => $nom($r['c'], $r['sp']) . ' → ' . $nom($r['c2'], $r['sp2']), $renomme), 'fiches' => $fiches, 'at' => date('Y-m-d H:i:s')];
        setting_put('opp_noms_2026_10_bilan', json_encode($bilan, JSON_UNESCAPED_UNICODE));
        if ($renomme) audit_log('opp_noms_2026_10', 'opportunity', count($renomme) . ' emplacement(s) renommé(s)', $bilan);
        setting_put('opp_noms_2026_10', '1');
    } catch (Throwable $e) { error_log('opp_noms_2026_10: ' . $e->getMessage()); }
}

/** Insert (id null) or update an opportunity; returns its id. */
/**
 * Zone de chalandise d'un emplacement (client, oct. 2026 : « récupérer du back-office
 * marque la zone de chalandise sur carte, en formes géométriques sur les codes postaux,
 * dans l'édition de chaque localisation » — maquette validée « ok code ») : la liste de
 * ses codes postaux. UN code postal n'appartient qu'à UNE zone (clé primaire `cp`) :
 * un code déjà pris par un autre emplacement est refusé et nommé.
 */
const ZONE_ORIGINES = ['cercle', 'forme', 'commune', 'province', 'manuel'];

function opp_zone_schema(): void
{
    static $ok = false;
    if ($ok) return;
    $ok = true;
    try {
        db()->exec('CREATE TABLE IF NOT EXISTS crm_opp_zone_cp (
            cp      VARCHAR(5)   NOT NULL PRIMARY KEY,
            opp_id  INT UNSIGNED NOT NULL,
            origine VARCHAR(12)  NOT NULL DEFAULT \'manuel\',
            par     VARCHAR(160) NOT NULL DEFAULT \'\',
            maj_le  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            KEY ix_crm_opp_zone_cp_opp (opp_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        db()->exec('CREATE TABLE IF NOT EXISTS crm_opp_zone (
            opp_id   INT UNSIGNED NOT NULL PRIMARY KEY,
            exclusif TINYINT(1)   NOT NULL DEFAULT 1,
            par      VARCHAR(160) NOT NULL DEFAULT \'\',
            maj_le   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    } catch (Throwable $e) { /* déjà créées / droits */ }
}

/** Toutes les zones : [{oppId, lieu, exclusif, cps: [{cp, origine}]}] (les autres lieux servent aux conflits). */
function opp_zones_toutes(): array
{
    opp_zone_schema();
    $z = [];
    try {
        foreach (db()->query('SELECT z.cp, z.opp_id, z.origine FROM crm_opp_zone_cp z ORDER BY z.opp_id, z.cp') as $r) {
            $id = (int) $r['opp_id'];
            $z[$id] ??= ['oppId' => $id, 'lieu' => '', 'exclusif' => true, 'cps' => []];
            $z[$id]['cps'][] = ['cp' => (string) $r['cp'], 'origine' => (string) $r['origine']];
        }
        foreach (db()->query('SELECT opp_id, exclusif FROM crm_opp_zone') as $r) {
            $id = (int) $r['opp_id'];
            $z[$id] ??= ['oppId' => $id, 'lieu' => '', 'exclusif' => true, 'cps' => []];
            $z[$id]['exclusif'] = (bool) $r['exclusif'];
        }
        if ($z) {
            $in = implode(',', array_map('intval', array_keys($z)));
            foreach (db()->query("SELECT id, city, spot FROM cd_opportunities WHERE id IN ($in)") as $o) {
                $z[(int) $o['id']]['lieu'] = trim(implode(' — ', array_filter([trim((string) $o['city']), trim((string) $o['spot'])], 'strlen')));
            }
        }
    } catch (Throwable $e) { /* tables absentes */ }
    return array_values($z);
}

/** Remplace la zone d'un emplacement. Un code d'une autre zone → rien n'est écrit, les conflits sont rendus. */
function opp_zone_ecrire(int $oppId, array $cps, bool $exclusif): array
{
    opp_zone_schema();
    $pdo = db();
    $st = $pdo->prepare('SELECT id FROM cd_opportunities WHERE id = ?');
    $st->execute([$oppId]);
    if (!$st->fetchColumn()) return ['error' => 'introuvable'];
    $propres = [];
    foreach (array_slice($cps, 0, 600) as $c) {
        $cp = preg_replace('/\D/', '', (string) (is_array($c) ? ($c['cp'] ?? '') : $c));
        if (!preg_match('/^\d{4}$/', $cp)) continue;
        $o = is_array($c) ? (string) ($c['origine'] ?? 'manuel') : 'manuel';
        $propres[$cp] = in_array($o, ZONE_ORIGINES, true) ? $o : 'manuel';
    }
    $par = (string) (crm_current_user()['name'] ?? '');
    try {
        $pdo->beginTransaction();
        $conflits = [];
        if ($propres) {
            $marks = implode(',', array_fill(0, count($propres), '?'));
            $q = $pdo->prepare("SELECT z.cp, z.opp_id, o.city, o.spot FROM crm_opp_zone_cp z LEFT JOIN cd_opportunities o ON o.id = z.opp_id
                                WHERE z.cp IN ($marks) AND z.opp_id <> ? FOR UPDATE");
            $q->execute([...array_map('strval', array_keys($propres)), $oppId]);
            foreach ($q->fetchAll() as $r) {
                $conflits[] = ['cp' => (string) $r['cp'], 'oppId' => (int) $r['opp_id'],
                    'lieu' => trim(implode(' — ', array_filter([trim((string) $r['city']), trim((string) $r['spot'])], 'strlen'))) ?: ('Emplacement ' . $r['opp_id'])];
            }
        }
        if ($conflits) { $pdo->rollBack(); return ['error' => 'conflit', 'conflits' => $conflits]; }
        $pdo->prepare('DELETE FROM crm_opp_zone_cp WHERE opp_id = ?')->execute([$oppId]);
        $ins = $pdo->prepare('INSERT INTO crm_opp_zone_cp (cp, opp_id, origine, par) VALUES (?,?,?,?)');
        foreach ($propres as $cp => $o) $ins->execute([(string) $cp, $oppId, $o, $par]);
        $pdo->prepare('INSERT INTO crm_opp_zone (opp_id, exclusif, par) VALUES (?,?,?) ON DUPLICATE KEY UPDATE exclusif = VALUES(exclusif), par = VALUES(par)')
            ->execute([$oppId, $exclusif ? 1 : 0, $par]);
        $pdo->commit();
    } catch (Throwable $e) {
        try { if ($pdo->inTransaction()) $pdo->rollBack(); } catch (Throwable $x) {}
        error_log('opp_zone_ecrire: ' . $e->getMessage());
        return ['error' => 'ecriture'];
    }
    audit_log('opp_zone', 'opportunity', (string) $oppId, ['cps' => count($propres), 'exclusif' => $exclusif]);
    return ['ok' => true, 'n' => count($propres)];
}

function opp_save(?int $id, array $b): int
{
    opp_ensure_market_columns();                    // crée postal_code au besoin
    $kinds = ['avail', 'signed', 'works', 'prospect'];
    $f = [
        'position'   => (int) ($b['position'] ?? 0),
        'city'       => mb_substr(opp_nom_propre((string) ($b['city'] ?? '')), 0, 80),
        'spot'       => mb_substr(opp_nom_propre((string) ($b['spot'] ?? '')), 0, 120),
        'postal_code' => mb_substr(trim((string) ($b['postalCode'] ?? '')), 0, 12),
        'surface'    => mb_substr(trim((string) ($b['surface'] ?? '')), 0, 20),
        'revenue'    => mb_substr(trim((string) ($b['revenue'] ?? '')), 0, 20),
        'investment' => mb_substr(trim((string) ($b['investment'] ?? '')), 0, 20),
        'completion' => mb_substr(trim((string) ($b['completion'] ?? '')), 0, 20),
        'status'     => mb_substr(trim((string) ($b['status'] ?? '')), 0, 40),
        'kind'       => in_array($b['kind'] ?? '', $kinds, true) ? $b['kind'] : 'prospect',
        'archived'   => !empty($b['archived']) ? 1 : 0,
    ];
    // seul un emplacement disponible peut être proposé sur la page franchise
    if (opp_has_landing_flag()) {
        $f['on_landing'] = ($f['kind'] === 'avail' && !empty($b['onLanding'])) ? 1 : 0;
    }
    // coordonnées pour la carte de la page franchise (migration landing-map.sql)
    if (opp_has_map_columns()) {
        $lat = $b['lat'] ?? null;
        $lng = $b['lng'] ?? null;
        $f['lat'] = is_numeric($lat) && $lat >= -90 && $lat <= 90 ? (float) $lat : null;
        $f['lng'] = is_numeric($lng) && $lng >= -180 && $lng <= 180 ? (float) $lng : null;
    }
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

/* ---- carrousel « En images » de la page franchise (fl_photos) ---- */

/** La table fl_photos existe-t-elle ? (migration landing-photos.sql passée) */
function photos_ready(): bool
{
    static $has = null;
    if ($has === null) {
        try { $has = (bool) db()->query("SHOW TABLES LIKE 'fl_photos'")->fetch(); }
        catch (Throwable $e) { $has = false; }
    }
    return $has;
}

/** Toutes les diapositives (actives ou non) pour l'écran de gestion. */
function photos_all(): array
{
    if (!photos_ready()) return [];
    $rows = db()->query('SELECT * FROM fl_photos ORDER BY position, id')->fetchAll();
    return array_map(fn($r) => [
        'id' => (int) $r['id'], 'position' => (int) $r['position'],
        'src' => $r['src'], 'tint' => $r['tint'], 'imgW' => $r['img_w'],
        'titleFr' => $r['title_fr'], 'subFr' => $r['sub_fr'],
        'titleNl' => $r['title_nl'], 'subNl' => $r['sub_nl'],
        'active' => (bool) $r['active'],
    ], $rows);
}

/** Crée (id null) ou met à jour une diapositive ; renvoie son id. */
function photo_save(?int $id, array $b): int
{
    $f = [
        'position' => (int) ($b['position'] ?? 0),
        'src'      => mb_substr(trim((string) ($b['src'] ?? '')), 0, 255),
        'tint'     => mb_substr(trim((string) ($b['tint'] ?? '')), 0, 20) ?: null,
        'img_w'    => mb_substr(trim((string) ($b['imgW'] ?? '')), 0, 10) ?: null,
        'title_fr' => mb_substr(trim((string) ($b['titleFr'] ?? '')), 0, 160),
        'sub_fr'   => mb_substr(trim((string) ($b['subFr'] ?? '')), 0, 200) ?: null,
        'title_nl' => mb_substr(trim((string) ($b['titleNl'] ?? '')), 0, 160) ?: null,
        'sub_nl'   => mb_substr(trim((string) ($b['subNl'] ?? '')), 0, 200) ?: null,
        'active'   => !empty($b['active']) ? 1 : 0,
    ];
    if ($f['title_fr'] === '') out(['error' => 'title_required'], 422);
    if ($id === null) {
        if ($f['src'] === '') $f['src'] = 'img/croissant.png';
        $cols = implode(',', array_keys($f));
        $ph = implode(',', array_fill(0, count($f), '?'));
        db()->prepare("INSERT INTO fl_photos ($cols) VALUES ($ph)")->execute(array_values($f));
        return (int) db()->lastInsertId();
    }
    $set = implode(', ', array_map(fn ($k) => "$k = ?", array_keys($f)));
    db()->prepare("UPDATE fl_photos SET $set WHERE id = ?")->execute([...array_values($f), $id]);
    return $id;
}

/** Photo téléversée pour une diapositive → /crm/uploads/site/, plein cadre. */
function photo_image(int $id): array
{
    if (empty($_FILES['photo']) || ($_FILES['photo']['error'] ?? 1) !== UPLOAD_ERR_OK) {
        out(['error' => 'no_file'], 422);
    }
    $f = $_FILES['photo'];
    $ext = strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true)) out(['error' => 'bad_type'], 422);
    if ((int) $f['size'] > 5 * 1024 * 1024) out(['error' => 'too_large'], 422);
    $dir = __DIR__ . '/../uploads/site';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) out(['error' => 'mkdir_failed'], 500);
    $name = $id . '-' . bin2hex(random_bytes(4)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], "$dir/$name")) out(['error' => 'save_failed'], 500);
    $web = '/crm/uploads/site/' . $name;
    db()->prepare('UPDATE fl_photos SET src = ?, img_w = NULL WHERE id = ?')->execute([$web, $id]);
    return ['ok' => true, 'src' => $web];
}

/** Photo d'un membre de l'équipe (section « L'équipe » de la landing) →
 *  /crm/uploads/site/team-*.ext ; l'URL est reprise dans le JSON landing_team. */
function team_photo(): array
{
    if (empty($_FILES['photo']) || ($_FILES['photo']['error'] ?? 1) !== UPLOAD_ERR_OK) {
        out(['error' => 'no_file'], 422);
    }
    $f = $_FILES['photo'];
    $ext = strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) out(['error' => 'bad_type'], 422);
    if ((int) $f['size'] > 5 * 1024 * 1024) out(['error' => 'too_large'], 422);
    $dir = __DIR__ . '/../uploads/site';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) out(['error' => 'mkdir_failed'], 500);
    $name = 'team-' . bin2hex(random_bytes(5)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], "$dir/$name")) out(['error' => 'save_failed'], 500);
    return ['ok' => true, 'url' => '/crm/uploads/site/' . $name];
}

/* ---- carrousel « En vidéo » de la page franchise (fl_videos, 1 à 5) ---- */

/**
 * La table du carrousel se crée toute seule, comme le reste du schéma.
 *
 * Elle n'était créée par AUCUN code : elle attendait l'import manuel de
 * app/db/landing-videos.sql. Tant que personne ne l'avait fait, le CRM
 * renvoyait une liste vide sans rien dire et la page franchise n'affichait
 * aucune vidéo — un réglage qui semblait cassé alors qu'il manquait sa table.
 */
function videos_ready(): bool
{
    static $has = null;
    if ($has !== null) return $has;
    try {
        db()->exec(
            'CREATE TABLE IF NOT EXISTS fl_videos (
               id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
               position INT UNSIGNED NOT NULL DEFAULT 0,
               url      VARCHAR(500) NULL,
               title_fr VARCHAR(160) NOT NULL,
               sub_fr   VARCHAR(200) NULL,
               title_nl VARCHAR(160) NULL,
               sub_nl   VARCHAR(200) NULL,
               portrait TINYINT(1)   NOT NULL DEFAULT 0,
               active   TINYINT(1)   NOT NULL DEFAULT 1
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        // Table créée avant l'ajout de « portrait » : on la rattrape.
        $hasCol = (bool) db()->query("SHOW COLUMNS FROM fl_videos LIKE 'portrait'")->fetch();
        if (!$hasCol) db()->exec('ALTER TABLE fl_videos ADD COLUMN portrait TINYINT(1) NOT NULL DEFAULT 0');
        $has = true;
    } catch (Throwable $e) { $has = false; }
    return $has;
}

function videos_all(): array
{
    if (!videos_ready()) return [];
    $rows = db()->query('SELECT * FROM fl_videos ORDER BY position, id')->fetchAll();
    return array_map(fn($r) => [
        'id' => (int) $r['id'], 'position' => (int) $r['position'],
        'url' => (string) ($r['url'] ?? ''),
        'titleFr' => $r['title_fr'], 'subFr' => $r['sub_fr'],
        'titleNl' => $r['title_nl'], 'subNl' => $r['sub_nl'],
        'portrait' => (bool) ($r['portrait'] ?? 0),
        'active' => (bool) $r['active'],
    ], $rows);
}

/** Retire du disque un fichier vidéo précédemment téléversé (jamais les liens
 *  externes) — nettoyage des restes de l'ancienne fonction de téléversement. */
function video_unlink_upload(string $url): void
{
    if (strpos($url, '/crm/uploads/site/') === 0) {
        @unlink(__DIR__ . '/../uploads/site/' . basename($url));
    }
}

/** La colonne « portrait » existe-t-elle (migration landing-videos-portrait.sql) ? */
function videos_portrait_ready(): bool
{
    static $has = null;
    if ($has === null) {
        try { $has = (bool) db()->query("SHOW COLUMNS FROM fl_videos LIKE 'portrait'")->fetch(); }
        catch (Throwable $e) { $has = false; }
    }
    return $has;
}

/** Crée (id null) ou met à jour une vidéo, en préservant « entre 1 et 5 ». */
function video_save(?int $id, array $b): int
{
    $f = [
        'position' => (int) ($b['position'] ?? 0),
        'url'      => mb_substr(trim((string) ($b['url'] ?? '')), 0, 500) ?: null,
        'title_fr' => mb_substr(trim((string) ($b['titleFr'] ?? '')), 0, 160),
        'sub_fr'   => mb_substr(trim((string) ($b['subFr'] ?? '')), 0, 200) ?: null,
        'title_nl' => mb_substr(trim((string) ($b['titleNl'] ?? '')), 0, 160) ?: null,
        'sub_nl'   => mb_substr(trim((string) ($b['subNl'] ?? '')), 0, 200) ?: null,
        'active'   => !empty($b['active']) ? 1 : 0,
    ];
    if (videos_portrait_ready()) {
        $f['portrait'] = !empty($b['portrait']) ? 1 : 0;
    }
    if ($f['title_fr'] === '') out(['error' => 'title_required'], 422);
    $pdo = db();
    if ($id === null) {
        if ((int) $pdo->query('SELECT COUNT(*) FROM fl_videos')->fetchColumn() >= 5) {
            out(['error' => 'max_five', 'message' => 'Le carrousel accepte 5 vidéos au maximum.'], 422);
        }
        $cols = implode(',', array_keys($f));
        $ph = implode(',', array_fill(0, count($f), '?'));
        $pdo->prepare("INSERT INTO fl_videos ($cols) VALUES ($ph)")->execute(array_values($f));
        return (int) $pdo->lastInsertId();
    }
    if (!$f['active']) {
        $st = $pdo->prepare('SELECT COUNT(*) FROM fl_videos WHERE active = 1 AND id <> ?');
        $st->execute([$id]);
        if ((int) $st->fetchColumn() === 0) {
            out(['error' => 'min_one', 'message' => 'Le carrousel garde toujours au moins une vidéo visible.'], 422);
        }
    }
    $set = implode(', ', array_map(fn ($k) => "$k = ?", array_keys($f)));
    $pdo->prepare("UPDATE fl_videos SET $set WHERE id = ?")->execute([...array_values($f), $id]);
    return $id;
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

/**
 * Migration auto-appliquée : modèles de documents v2 — code (slug), description,
 * format de sortie, statut actif/archivé, et rattachement MULTI-étapes via la
 * table pivot crm_doc_template_stages (avec « obligatoire » et déclencheur).
 * Idempotent ; cf. migration 015_doc_templates_v2.sql pour l'équivalent SQL.
 */
function ensure_doc_templates_v2(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        foreach ([
            'code'        => "ADD COLUMN code VARCHAR(80) NULL AFTER name",
            'description' => "ADD COLUMN description VARCHAR(255) NULL AFTER code",
            'fmt'         => "ADD COLUMN fmt VARCHAR(10) NOT NULL DEFAULT 'pdf' AFTER description",
            'active'      => "ADD COLUMN active TINYINT(1) NOT NULL DEFAULT 1 AFTER fmt",
            // Annexes d'un modèle (le DIP et ses huit annexes) : un modèle
            // peut être l'annexe n° N d'un autre ; il se génère avec lui.
            'annexe_de'   => 'ADD COLUMN annexe_de INT UNSIGNED NULL',
            'annexe_no'   => 'ADD COLUMN annexe_no TINYINT UNSIGNED NULL',
            // L'annexe exige un fichier joint (certificats, bilans…) : sans
            // lui, la génération le dit.
            'piece_exigee' => 'ADD COLUMN piece_exigee TINYINT(1) NOT NULL DEFAULT 0',
            // Le document part avec l'étude de marché COMPLÈTE de
            // l'emplacement du candidat (annexe 4 du DIP).
            'joint_etude' => 'ADD COLUMN joint_etude TINYINT(1) NOT NULL DEFAULT 0',
        ] as $col => $ddl) {
            $has = (bool) db()->query("SHOW COLUMNS FROM crm_doc_templates LIKE '$col'")->fetch();
            if (!$has) db()->exec("ALTER TABLE crm_doc_templates $ddl");
        }
        db()->exec('CREATE TABLE IF NOT EXISTS crm_doc_template_stages (
            id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            template_id INT UNSIGNED NOT NULL,
            stage_label VARCHAR(160) NOT NULL,
            required    TINYINT(1) NOT NULL DEFAULT 0,
            trig        VARCHAR(20) NOT NULL DEFAULT \'manuel\',
            position    INT UNSIGNED NOT NULL DEFAULT 0,
            INDEX idx_crm_tpl_stages_tpl (template_id),
            INDEX idx_crm_tpl_stages_stage (stage_label)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        // Migration douce : l'ancien rattachement 1-étape (stage_label) rejoint le pivot.
        db()->exec("INSERT INTO crm_doc_template_stages (template_id, stage_label, required, trig, position)
                    SELECT t.id, t.stage_label, 0, 'manuel', 0 FROM crm_doc_templates t
                    WHERE t.stage_label IS NOT NULL AND t.stage_label <> ''
                      AND NOT EXISTS (SELECT 1 FROM crm_doc_template_stages s WHERE s.template_id = t.id)");
        // Valeur par défaut d'une variable personnalisée (encodée dans le modèle,
        // ajustable à la génération) — Paramètres → Documents → Variables.
        $has = (bool) db()->query("SHOW COLUMNS FROM crm_doc_variables LIKE 'default_value'")->fetch();
        if (!$has) db()->exec('ALTER TABLE crm_doc_variables ADD COLUMN default_value VARCHAR(500) NULL');
    } catch (Throwable $e) { /* déjà appliquée / droits : sans gravité */ }
}

/** All templates, each with its ordered list of merge variables. */
function templates_all(): array
{
    ensure_template_files_table();
    ensure_doc_templates_v2();
    crm_dip_2026_10();
    crm_dip_maj();
    $tpls = db()->query('SELECT * FROM crm_doc_templates ORDER BY name')->fetchAll();
    $byTpl = [];
    foreach (db()->query('SELECT * FROM crm_doc_variables ORDER BY position, id') as $v) {
        $byTpl[(int) $v['template_id']][] = [
            'key' => $v['var_key'], 'label' => $v['label'], 'source' => $v['source'], 'required' => (int) $v['required'] === 1,
            'defaultValue' => (string) ($v['default_value'] ?? ''),
        ];
    }
    $filesByTpl = [];
    foreach (db()->query('SELECT id, template_id, name, file_path, mime, created_at FROM crm_template_files ORDER BY position, id') as $f) {
        $filesByTpl[(int) $f['template_id']][] = [
            'id' => (int) $f['id'], 'name' => (string) $f['name'],
            'fileUrl' => ((string) $f['file_path'] !== '' ? (string) $f['file_path'] : '/crm/api/template-files/' . (int) $f['id'] . '/raw'),
            'mime' => $f['mime'], 'createdAt' => $f['created_at'],
        ];
    }
    $stagesByTpl = [];
    try {
        foreach (db()->query('SELECT template_id, stage_label, required, trig FROM crm_doc_template_stages ORDER BY position, id') as $s) {
            $stagesByTpl[(int) $s['template_id']][] = [
                'stageLabel' => (string) $s['stage_label'], 'required' => (int) $s['required'] === 1, 'trigger' => (string) $s['trig'],
            ];
        }
    } catch (Throwable $e) { /* pivot absent (droits) : liens vides */ }
    return array_map(fn ($t) => [
        'id'        => (int) $t['id'],
        'typeId'    => $t['type_id'] !== null ? (int) $t['type_id'] : null,
        'name'      => $t['name'],
        'code'      => (string) ($t['code'] ?? ''),
        'description' => (string) ($t['description'] ?? ''),
        'format'    => in_array($t['fmt'] ?? 'pdf', ['pdf', 'html'], true) ? $t['fmt'] : 'pdf',
        'active'    => (int) ($t['active'] ?? 1) === 1,
        'body'      => $t['body'],
        'stageLabel' => $t['stage_label'] ?? '',
        'stages'    => $stagesByTpl[(int) $t['id']] ?? [],
        'variables' => $byTpl[(int) $t['id']] ?? [],
        'annexes'   => $filesByTpl[(int) $t['id']] ?? [],
        'annexeDe'  => isset($t['annexe_de']) && $t['annexe_de'] !== null ? (int) $t['annexe_de'] : null,
        'annexeNo'  => isset($t['annexe_no']) && $t['annexe_no'] !== null ? (int) $t['annexe_no'] : null,
        'pieceExigee' => (int) ($t['piece_exigee'] ?? 0) === 1,
        'jointEtude' => (int) ($t['joint_etude'] ?? 0) === 1,
        'updatedAt' => $t['updated_at'],
    ], $tpls);
}

/**
 * Rattachement « annexe n° N de tel modèle » — clé absente = conservé.
 * Un seul niveau : l'annexe d'une annexe, ou un modèle annexe de lui-même,
 * est refusé (ramené à « pas une annexe »).
 */
function template_annexe_save(int $id, array $b): void
{
    $sets = [];
    $args = [];
    if (array_key_exists('annexeDe', $b)) {
        $de = is_numeric($b['annexeDe'] ?? null) ? (int) $b['annexeDe'] : 0;
        if ($de > 0 && $de !== $id) {
            $st = db()->prepare('SELECT annexe_de FROM crm_doc_templates WHERE id = ?');
            $st->execute([$de]);
            $p = $st->fetch();
            $aDesAnnexes = (int) db()->query('SELECT COUNT(*) FROM crm_doc_templates WHERE annexe_de = ' . $id)->fetchColumn() > 0;
            if (!$p || $p['annexe_de'] !== null || $aDesAnnexes) $de = 0;
        } else {
            $de = 0;
        }
        $sets[] = 'annexe_de = ?'; $args[] = $de > 0 ? $de : null;
        $no = is_numeric($b['annexeNo'] ?? null) ? max(1, min(99, (int) $b['annexeNo'])) : null;
        $sets[] = 'annexe_no = ?'; $args[] = $de > 0 ? $no : null;
    }
    if (array_key_exists('pieceExigee', $b)) { $sets[] = 'piece_exigee = ?'; $args[] = !empty($b['pieceExigee']) ? 1 : 0; }
    if (array_key_exists('jointEtude', $b)) { $sets[] = 'joint_etude = ?'; $args[] = !empty($b['jointEtude']) ? 1 : 0; }
    if (!$sets) return;
    $args[] = $id;
    db()->prepare('UPDATE crm_doc_templates SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($args);
}

/**
 * Étude de marché COMPLÈTE de l'emplacement du candidat, prête à joindre —
 * l'annexe 4 du DIP (« état du marché local »). L'emplacement reste la seule
 * source : rien n'est copié. [] : pas d'emplacement rattaché, ou pas d'étude.
 */
function etude_emplacement_piece(string $prospect): array
{
    try {
        $st = db()->prepare('SELECT opp_id FROM crm_candidates WHERE name = ? AND opp_id IS NOT NULL ORDER BY id DESC LIMIT 1');
        $st->execute([$prospect]);
        $opp = (int) ($st->fetchColumn() ?: 0);
    } catch (Throwable $e) { return []; }
    return $opp > 0 ? etude_par_opp($opp) : [];
}

function etude_par_opp(int $opp): array
{
    try {
        opp_ensure_market_columns();
        $st = db()->prepare('SELECT city, market_full_file FROM cd_opportunities WHERE id = ?');
        $st->execute([$opp]);
        $o = $st->fetch();
    } catch (Throwable $e) { return []; }
    $fp = (string) ($o['market_full_file'] ?? '');
    if (!$o || $fp === '') return [];
    $path = __DIR__ . '/../uploads/opportunities/' . basename($fp);
    $data = is_file($path) ? (string) @file_get_contents($path) : '';
    if ($data === '') return [];
    $ville = trim((string) ($o['city'] ?? ''));
    return [['filename' => 'Étude de marché' . ($ville !== '' ? ' — ' . $ville : '') . '.pdf', 'mime' => 'application/pdf', 'data' => $data, 'key' => 'etude:' . $opp]];
}

/** Le modèle d'un document part-il avec l'étude de marché de l'emplacement ? */
function template_joint_etude(int $tplId): bool
{
    if ($tplId <= 0) return false;
    try {
        $st = db()->prepare('SELECT joint_etude FROM crm_doc_templates WHERE id = ?');
        $st->execute([$tplId]);
        return (int) ($st->fetchColumn() ?: 0) === 1;
    } catch (Throwable $e) { return false; }
}

function doc_valeurs_schema(): void
{
    static $ok = false;
    if ($ok) return;
    $ok = true;
    try {
        db()->exec('CREATE TABLE IF NOT EXISTS crm_doc_valeurs (
            id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            prospect VARCHAR(160) NOT NULL,
            var_key  VARCHAR(60)  NOT NULL,
            valeur   TEXT NOT NULL,
            par      VARCHAR(160) NOT NULL DEFAULT \'\',
            maj_le   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            UNIQUE KEY uq_crm_doc_valeurs (prospect, var_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    } catch (Throwable $e) { /* déjà créée / droits */ }
}

/** Valeurs retenues pour un candidat (par son nom, comme ses documents). */
function doc_valeurs_lire(string $prospect): array
{
    $prospect = trim($prospect);
    if ($prospect === '') return [];
    doc_valeurs_schema();
    try {
        $st = db()->prepare('SELECT var_key, valeur FROM crm_doc_valeurs WHERE prospect = ?');
        $st->execute([$prospect]);
        $out = [];
        foreach ($st->fetchAll() as $r) $out[(string) $r['var_key']] = (string) $r['valeur'];
        return $out;
    } catch (Throwable $e) { return []; }
}

/** Retient les valeurs saisies à la génération ; une valeur vide est oubliée. */
function doc_valeurs_ecrire(string $prospect, array $valeurs): int
{
    $prospect = mb_substr(trim($prospect), 0, 160);
    if ($prospect === '') return 0;
    doc_valeurs_schema();
    $par = (string) (crm_current_user()['name'] ?? '');
    $up = db()->prepare('INSERT INTO crm_doc_valeurs (prospect, var_key, valeur, par) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur), par = VALUES(par)');
    $del = db()->prepare('DELETE FROM crm_doc_valeurs WHERE prospect = ? AND var_key = ?');
    $n = 0;
    foreach (array_slice($valeurs, 0, 120, true) as $k => $v) {
        $k = (string) $k;
        if (!preg_match('/^[\w.-]{1,60}$/', $k)) continue;
        $v = mb_substr(trim((string) $v), 0, 4000);
        if ($v === '') { $del->execute([$prospect, $k]); continue; }
        $up->execute([$prospect, $k, $v, $par]);
        $n++;
    }
    return $n;
}

/**
 * Conditions du contrat (client, oct. 2026 : « les variables des contrats sont les
 * mêmes pour tous les DIP, avec possibilité de varier ou adapter pour chaque
 * localisation si nécessaire ») : une valeur pour le RÉSEAU (portée 'reseau'),
 * remplacée au besoin pour UN emplacement (portée 'opp:<id>'). La génération
 * prend, dans l'ordre : ce qui a déjà été retenu pour le candidat (son DIP) →
 * son emplacement → le réseau → la valeur par défaut du modèle.
 */
function doc_termes_schema(): void
{
    static $ok = false;
    if ($ok) return;
    $ok = true;
    try {
        db()->exec('CREATE TABLE IF NOT EXISTS crm_doc_termes (
            portee  VARCHAR(40) NOT NULL,
            var_key VARCHAR(60) NOT NULL,
            valeur  TEXT NOT NULL,
            par     VARCHAR(160) NOT NULL DEFAULT \'\',
            maj_le  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (portee, var_key)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    } catch (Throwable $e) { /* déjà créée / droits */ }
}

/** Toutes les conditions : ['reseau' => [clé => valeur], 'lieux' => [oppId => [clé => valeur]]]. */
function doc_termes_lire(): array
{
    doc_termes_schema();
    $out = ['reseau' => (object) [], 'lieux' => (object) []];
    $res = []; $lieux = [];
    try {
        foreach (db()->query('SELECT portee, var_key, valeur FROM crm_doc_termes') as $r) {
            $p = (string) $r['portee'];
            if ($p === 'reseau') $res[(string) $r['var_key']] = (string) $r['valeur'];
            elseif (preg_match('/^opp:(\d+)$/', $p, $m)) $lieux[(int) $m[1]][(string) $r['var_key']] = (string) $r['valeur'];
        }
    } catch (Throwable $e) { /* table absente */ }
    if ($res) $out['reseau'] = $res;
    if ($lieux) $out['lieux'] = $lieux;
    return $out;
}

/** Enregistre les conditions d'une portée ; une valeur vide retire la ligne (retour au réseau / au défaut). */
function doc_termes_ecrire(string $portee, array $valeurs): int
{
    if ($portee !== 'reseau' && !preg_match('/^opp:[1-9]\d{0,9}$/', $portee)) return -1;
    doc_termes_schema();
    $par = (string) (crm_current_user()['name'] ?? '');
    $up = db()->prepare('INSERT INTO crm_doc_termes (portee, var_key, valeur, par) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur), par = VALUES(par)');
    $del = db()->prepare('DELETE FROM crm_doc_termes WHERE portee = ? AND var_key = ?');
    $n = 0;
    foreach (array_slice($valeurs, 0, 120, true) as $k => $v) {
        $k = (string) $k;
        if (!preg_match('/^[\w.-]{1,60}$/', $k)) continue;
        $v = mb_substr(trim((string) $v), 0, 4000);
        if ($v === '') { $del->execute([$portee, $k]); continue; }
        $up->execute([$portee, $k, $v, $par]);
        $n++;
    }
    audit_log('doc_termes', 'settings', $portee, ['n' => $n, 'cles' => array_slice(array_keys($valeurs), 0, 40)]);
    return $n;
}

/**
 * Version des textes du DIP (lib/dip_2026_10.php). À AUGMENTER quand la lib
 * change : crm_dip_maj() pose alors la nouvelle version sur la base, modèle
 * par modèle, seulement là où le texte est encore une version connue
 * (DIP_ANCIENS) — un texte retouché par le client n'est jamais écrasé.
 * 3 : termes partagés DIP ↔ contrat en variables, parties et dates du contrat,
 * corrections (marché belge, un mois, 2001, Résiliés, année 2023).
 * 4 : Annexe 9 « Programme de formation et compétences à acquérir » (modèle
 * créé là où il manque) ; le DIP la cite (liste des annexes, section 6).
 * 5 : sauts de page (titres gardés avec la suite, orphelines/veuves, en-têtes de
 * tableau répétés, longues lignes coupées) ; l'annexe 7 devient « Contrat de
 * franchise », type Contrat (DIP_ANCIENS_NOMS).
 */
const DIP_LIB_VERSION = 5;
const DIP_ANCIENS = [
    'dip' => ['c0bfebad8fbf102cc720aef5b07a51ff01358dba', 'f555002acae300db4354c8730d7f214ff70658dc', '4ee9f2f0526be3264c8d6a970f6241caa9cd6440'],
    'dip-annexe-1' => ['bbf6fda49efc18dbb03c5cb9af1c10c73621b2e0'],
    'dip-annexe-2' => ['457f1e56b0ce402be843b54c4d0ebc6dd935b171'],
    'dip-annexe-3' => ['6dd821c15657cd5defdf385321a7c3bd5145c8c7'],
    'dip-annexe-4' => ['d3afd1f32fd4b41074cdafe57654d7ca35e65920'],
    'dip-annexe-5' => ['059140a08ea41023ecbce011d4e527a1c5a74d21'],
    'dip-annexe-6' => ['34d081618ece33b9c56c717ea45b1fd0499a5c17'],
    'dip-annexe-7' => ['6a1ec5847453f08e694da05d1a46277aaab31983', '4b58dab12800118c55934a16a73fb509f51beef8', '224b35e3576394841c5501b8e832bbd18dff0439'],
    'dip-annexe-8' => ['99a50fe476a5372a7a55f7868a4ec8d05dfe4274'],
    'dip-annexe-9' => ['7724d5b1918f315a68d9f15aa215c1b1f9068104'],
];
/** Noms des versions précédentes : renommés, jamais un nom choisi par le client. */
const DIP_ANCIENS_NOMS = ['dip-annexe-7' => ['DIP · Annexe 7 — Projet de contrat de franchise']];
/** Valeurs par défaut des versions précédentes : remplacées, jamais un choix du client. */
const DIP_ANCIENS_DEFAUTS = ['garantie_bancaire' => ['40.000 € (quarante mille euros)']];

/** Type de document d'un modèle de la lib : « dip » (défaut) ou « contrat » (créé s'il manque). */
function dip_type_de(array $m): int
{
    $cle = ($m['type'] ?? '') === 'contrat' ? 'contrat' : 'dip';
    $st = db()->prepare('SELECT id FROM crm_doc_types WHERE type_key = ? LIMIT 1');
    $st->execute([$cle]);
    $id = (int) ($st->fetchColumn() ?: 0);
    return $id ?: doc_type_save($cle === 'contrat' ? ['key' => 'contrat', 'label' => 'Contrat'] : ['key' => 'dip', 'label' => 'DIP (information précontractuelle)']);
}

/** Première étape dont le nom contient « signature » (production : « Signature du contract »). */
function dip_etape_signature(): ?string
{
    foreach (db()->query('SELECT name FROM crm_stages ORDER BY position') as $s) {
        if (stripos((string) $s['name'], 'signature') !== false) return (string) $s['name'];
    }
    return null;
}

/** Le contrat (annexe 7) se génère aussi seul à l'étape « Signature ». */
function dip_lier_signature(int $tplId): void
{
    $etape = dip_etape_signature();
    if ($etape === null || $tplId <= 0) return;
    $st = db()->prepare('SELECT COUNT(*) FROM crm_doc_template_stages WHERE template_id = ? AND stage_label = ?');
    $st->execute([$tplId, $etape]);
    if ((int) $st->fetchColumn() > 0) return;
    $pos = (int) db()->query('SELECT COALESCE(MAX(position), -1) + 1 FROM crm_doc_template_stages WHERE template_id = ' . $tplId)->fetchColumn();
    db()->prepare("INSERT INTO crm_doc_template_stages (template_id, stage_label, required, trig, position) VALUES (?, ?, 1, 'manuel', ?)")->execute([$tplId, $etape, $pos]);
}

/**
 * Une annexe ajoutée à la lib après la reprise (annexe 9) : créée sous le DIP,
 * avec son type et ses étapes. Sans modèle « dip » (supprimé), rien.
 */
function dip_annexe_creer(array $m): string
{
    if ((int) $m['n'] === 0) return 'absent';
    $pdo = db();
    $st = $pdo->prepare('SELECT id, type_id FROM crm_doc_templates WHERE code = ? LIMIT 1');
    $st->execute(['dip']);
    $dip = $st->fetch();
    if (!$dip) return 'absent (pas de DIP)';
    $liens = [];
    $q = $pdo->prepare('SELECT stage_label, required, trig FROM crm_doc_template_stages WHERE template_id = ? ORDER BY position, id');
    $q->execute([(int) $dip['id']]);
    foreach ($q->fetchAll() as $l) $liens[] = ['stageLabel' => (string) $l['stage_label'], 'required' => (bool) $l['required'], 'trigger' => (string) $l['trig']];
    $id = template_save(null, [
        'typeId' => dip_type_de($m), 'name' => $m['nom'], 'code' => $m['code'], 'description' => $m['desc'] ?? '',
        'format' => 'pdf', 'active' => true, 'body' => $m['body'], 'stages' => $liens, 'variables' => $m['vars'],
    ]);
    $pdo->prepare('UPDATE crm_doc_templates SET annexe_de = ?, annexe_no = ?, piece_exigee = ?, joint_etude = ? WHERE id = ?')
        ->execute([(int) $dip['id'], (int) $m['n'], !empty($m['piece']) ? 1 : 0, !empty($m['etude']) ? 1 : 0, $id]);
    if (!empty($m['etape2'])) dip_lier_signature($id);
    return 'créé';
}

function crm_dip_maj(): void
{
    static $vu = false;
    if ($vu) return;
    $vu = true;
    // Un exemple de libellé (version 3) citait le nom d'un vrai candidat : remplacé.
    try {
        if (setting('dip_libelle_2026_10') !== '1') {
            db()->prepare("UPDATE crm_doc_variables SET label = ? WHERE var_key = 'franchise_representant'")
                ->execute(['Société du franchisé — représentant et qualité (ex. Monsieur Jean Dupont, en sa qualité de gérant)']);
            setting_put('dip_libelle_2026_10', '1');
        }
    } catch (Throwable $e) { /* table absente */ }
    try {
        if (setting('dip_2026_10') !== '1') return;   // la reprise pose directement la dernière version
        if ((int) (setting('dip_lib_version') ?? 0) >= DIP_LIB_VERSION) return;
        $pdo = db();
        $bilan = [];
        foreach ((require __DIR__ . '/lib/dip_2026_10.php') as $m) {
            $st = $pdo->prepare('SELECT id, body, name, type_id, description FROM crm_doc_templates WHERE code = ? LIMIT 1');
            $st->execute([$m['code']]);
            $t = $st->fetch();
            if (!$t) { $bilan[$m['code']] = dip_annexe_creer($m); continue; }
            $id = (int) $t['id'];
            if (!empty($m['etape2'])) dip_lier_signature($id);
            // Nom et type : seulement s'ils sont encore ceux d'une version précédente.
            if (in_array((string) $t['name'], DIP_ANCIENS_NOMS[$m['code']] ?? [], true)) {
                $typeDip = dip_type_de([]);
                $pdo->prepare('UPDATE crm_doc_templates SET name = ?, type_id = IF(type_id IS NULL OR type_id = ?, ?, type_id), description = IF(description IS NULL OR description = \'\', ?, description) WHERE id = ?')
                    ->execute([$m['nom'], $typeDip, dip_type_de($m), $m['desc'] ?? '', $id]);
                $bilan[$m['code'] . ' (nom)'] = $m['nom'];
            }
            $h = sha1((string) $t['body']);
            if ($h === sha1($m['body'])) { $bilan[$m['code']] = 'à jour'; continue; }
            if (!in_array($h, DIP_ANCIENS[$m['code']] ?? [], true)) { $bilan[$m['code']] = 'retouché : non touché'; continue; }
            $pdo->prepare('UPDATE crm_doc_templates SET body = ? WHERE id = ?')->execute([$m['body'], $id]);
            // Variables : la liste de la lib ; une valeur par défaut posée par le client reste.
            $avant = [];
            $q = $pdo->prepare('SELECT var_key, default_value FROM crm_doc_variables WHERE template_id = ?');
            $q->execute([$id]);
            foreach ($q->fetchAll() as $r) $avant[(string) $r['var_key']] = $r['default_value'];
            $pdo->prepare('DELETE FROM crm_doc_variables WHERE template_id = ?')->execute([$id]);
            $ins = $pdo->prepare('INSERT INTO crm_doc_variables (template_id, var_key, label, source, required, position, default_value) VALUES (?,?,?,?,?,?,?)');
            $pos = 0;
            foreach ($m['vars'] as $v) {
                $def = ($v['defaultValue'] ?? '') !== '' ? $v['defaultValue'] : null;
                if (array_key_exists($v['key'], $avant)) {
                    $a = $avant[$v['key']];
                    $ancien = $a === null || $a === '' || in_array($a, DIP_ANCIENS_DEFAUTS[$v['key']] ?? [], true);
                    if (!$ancien) $def = $a;
                }
                $ins->execute([$id, $v['key'], $v['label'], $v['source'], !empty($v['required']) ? 1 : 0, $pos++, $def]);
            }
            $bilan[$m['code']] = 'mis à jour';
        }
        setting_put('dip_lib_version', (string) DIP_LIB_VERSION);
        setting_put('dip_maj_bilan', json_encode(['version' => DIP_LIB_VERSION, 'modeles' => $bilan], JSON_UNESCAPED_UNICODE));
    } catch (Throwable $e) { error_log('dip_maj: ' . $e->getMessage()); }
}

/**
 * Reprise UNE fois (client, oct. 2026 : « le DIP, très important — retirer
 * les annexes du document et les créer dans le CRM comme annexes requises du
 * DIP ») : le DIP « GBXATL V2.0 » devient un modèle, et chacune de ses huit
 * annexes un modèle à part (annexe_de / annexe_no), tous reliés à l'étape
 * « DIP » comme obligatoires. Textes : lib/dip_2026_10.php (aucune donnée de
 * candidat ; numérotation des articles du contrat rétablie). Jamais en
 * double : un modèle de code « dip » déjà là arrête tout (une annexe ajoutée
 * ensuite à la lib est créée par crm_dip_maj). Les fichiers des
 * annexes 2, 3 et 5 (certificats, état général du marché, bilans) restent à
 * déposer sur leur modèle ; l'annexe 4 joint l'étude complète de l'emplacement.
 */
function crm_dip_2026_10(): void
{
    static $vu = false;
    if ($vu) return;
    $vu = true;
    try {
        if (setting('dip_2026_10') === '1') return;
        $pdo = db();
        if ((int) $pdo->query('SELECT COUNT(*) FROM crm_stages')->fetchColumn() === 0) return;   // pas encore d'étapes
        $st = $pdo->prepare('SELECT id FROM crm_doc_templates WHERE code = ? LIMIT 1');
        $st->execute(['dip']);
        if ($st->fetchColumn()) { setting_put('dip_2026_10', '1'); setting_put('dip_2026_10_bilan', json_encode(['deja' => true])); return; }
        $modeles = require __DIR__ . '/lib/dip_2026_10.php';
        $type = dip_type_de([]);
        // L'étape « DIP » (production : étape 7), à son nom.
        $etape = null;
        foreach ($pdo->query('SELECT name FROM crm_stages ORDER BY position') as $s) {
            if (preg_match('/(^|[^A-Za-z])DIP([^A-Za-z]|$)/', (string) $s['name'])) { $etape = (string) $s['name']; break; }
        }
        $liens = $etape !== null ? [['stageLabel' => $etape, 'required' => true, 'trigger' => 'manuel']] : [];
        $pdo->beginTransaction();
        $ids = [];
        $parent = 0;
        foreach ($modeles as $m) {
            $id = template_save(null, [
                'typeId' => dip_type_de($m), 'name' => $m['nom'], 'code' => $m['code'], 'description' => $m['desc'] ?? '',
                'format' => 'pdf', 'active' => true, 'body' => $m['body'], 'stages' => $liens, 'variables' => $m['vars'],
            ]);
            if ((int) $m['n'] === 0) { $parent = $id; }
            else {
                $pdo->prepare('UPDATE crm_doc_templates SET annexe_de = ?, annexe_no = ?, piece_exigee = ?, joint_etude = ? WHERE id = ?')
                    ->execute([$parent, (int) $m['n'], !empty($m['piece']) ? 1 : 0, !empty($m['etude']) ? 1 : 0, $id]);
            }
            $ids[$m['code']] = $id;
        }
        $pdo->commit();
        foreach ($modeles as $m) if (!empty($m['etape2'])) dip_lier_signature((int) $ids[$m['code']]);
        setting_put('dip_lib_version', (string) DIP_LIB_VERSION);
        setting_put('dip_2026_10', '1');
        setting_put('dip_2026_10_bilan', json_encode(['modeles' => $ids, 'etape' => $etape, 'type' => $type], JSON_UNESCAPED_UNICODE));
        audit_log('dip_2026_10', 'template', 'DIP', ['modeles' => count($ids), 'etape' => $etape]);
    } catch (Throwable $e) {
        try { if (db()->inTransaction()) db()->rollBack(); } catch (Throwable $x) {}
        error_log('dip_2026_10: ' . $e->getMessage());
    }
}

/** Insert (id null) or update a template, replacing its variables. Returns id. */
function template_save(?int $id, array $b): int
{
    ensure_doc_templates_v2();
    $pdo = db();
    $typeId = isset($b['typeId']) && $b['typeId'] !== null && $b['typeId'] !== '' ? (int) $b['typeId'] : null;
    $name = mb_substr(trim((string) ($b['name'] ?? '')), 0, 160);
    $body = (string) ($b['body'] ?? '');
    // Liens multi-étapes (pivot) ; stage_label reste synchronisé sur le premier
    // lien pour la compatibilité (recherche globale, anciens écrans).
    $links = [];
    foreach ((is_array($b['stages'] ?? null) ? $b['stages'] : []) as $l) {
        if (!is_array($l)) continue;
        $lbl = mb_substr(trim((string) ($l['stageLabel'] ?? '')), 0, 160);
        if ($lbl === '' || isset($links[$lbl])) continue;
        $links[$lbl] = [
            'required' => !empty($l['required']) ? 1 : 0,
            'trig'     => in_array($l['trigger'] ?? 'manuel', ['manuel', 'entree_etape'], true) ? (string) $l['trigger'] : 'manuel',
        ];
    }
    $stage = array_key_exists('stages', $b)
        ? (count($links) ? array_key_first($links) : null)
        : (isset($b['stageLabel']) && $b['stageLabel'] !== '' ? mb_substr((string) $b['stageLabel'], 0, 160) : null);
    $code = mb_substr(trim((string) ($b['code'] ?? '')), 0, 80) ?: null;
    $desc = mb_substr(trim((string) ($b['description'] ?? '')), 0, 255) ?: null;
    $fmt = in_array($b['format'] ?? 'pdf', ['pdf', 'html'], true) ? (string) $b['format'] : 'pdf';
    $active = array_key_exists('active', $b) ? (!empty($b['active']) ? 1 : 0) : 1;
    if ($id === null) {
        $pdo->prepare('INSERT INTO crm_doc_templates (type_id, name, code, description, fmt, active, body, stage_label) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$typeId, $name, $code, $desc, $fmt, $active, $body, $stage]);
        $id = (int) $pdo->lastInsertId();
    } else {
        $pdo->prepare('UPDATE crm_doc_templates SET type_id = ?, name = ?, code = ?, description = ?, fmt = ?, active = ?, body = ?, stage_label = ? WHERE id = ?')
            ->execute([$typeId, $name, $code, $desc, $fmt, $active, $body, $stage, $id]);
    }
    if (array_key_exists('stages', $b)) {
        $pdo->prepare('DELETE FROM crm_doc_template_stages WHERE template_id = ?')->execute([$id]);
        $insL = $pdo->prepare('INSERT INTO crm_doc_template_stages (template_id, stage_label, required, trig, position) VALUES (?,?,?,?,?)');
        $p = 0;
        foreach ($links as $lbl => $l) $insL->execute([$id, $lbl, $l['required'], $l['trig'], $p++]);
    }
    template_annexe_save($id, $b);
    $pdo->prepare('DELETE FROM crm_doc_variables WHERE template_id = ?')->execute([$id]);
    $ins = $pdo->prepare('INSERT INTO crm_doc_variables (template_id, var_key, label, source, required, position, default_value) VALUES (?,?,?,?,?,?,?)');
    $pos = 0;
    foreach ((is_array($b['variables'] ?? null) ? $b['variables'] : []) as $v) {
        if (!is_array($v)) continue;
        $key = mb_substr(trim((string) ($v['key'] ?? '')), 0, 60);
        if ($key === '') continue;
        $def = mb_substr(trim((string) ($v['defaultValue'] ?? '')), 0, 500);
        $ins->execute([$id, $key, mb_substr((string) ($v['label'] ?? $key), 0, 160), mb_substr((string) ($v['source'] ?? 'manual'), 0, 40), !empty($v['required']) ? 1 : 0, $pos++, $def !== '' ? $def : null]);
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
    $sql = 'SELECT d.id, d.type_id, d.template_id, d.name, d.prospect, d.stage_label, d.status, d.source_kind, d.file_path, d.ai_at, d.created_by, d.created_at, t.label AS type_label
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
        'sourceKind' => $r['source_kind'] ?? 'genere',
        'fileUrl'    => $r['file_path'] ?: null,
        'analyzed'   => !empty($r['ai_at']),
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
        'sourceKind' => $r['source_kind'] ?? 'genere',
        'fileUrl'    => $r['file_path'] ?: null,
        'mime'       => $r['mime'] ?: null,
        'ai'         => empty($r['ai_at']) ? null : [
            'summary' => $r['ai_summary'],
            'fields'  => json_decode((string) ($r['ai_fields'] ?? '[]'), true) ?: [],
            'alerts'  => json_decode((string) ($r['ai_alerts'] ?? '[]'), true) ?: [],
            'model'   => $r['ai_model'],
            'at'      => $r['ai_at'],
        ],
        'createdBy'  => $r['created_by'],
        'createdAt'  => $r['created_at'],
    ];
}

/* ---- réglages (crm_settings) + interprétation IA (Module 3) ---- */

/** Read a single setting value, or null. */
function setting(string $key): ?string
{
    try {
        $st = db()->prepare('SELECT svalue FROM crm_settings WHERE skey = ?');
        $st->execute([$key]);
        $v = $st->fetchColumn();
        return ($v === false || $v === null || $v === '') ? null : (string) $v;
    } catch (Throwable $e) { return null; }
}

function setting_put(string $key, string $value): void
{
    db()->prepare('INSERT INTO crm_settings (skey, svalue) VALUES (?, ?) ON DUPLICATE KEY UPDATE svalue = VALUES(svalue)')
        ->execute([$key, $value]);
}

/**
 * Incrémente la révision d'état. À appeler après TOUTE écriture directe dans
 * une table possédée par /state (crm_candidates…) faite hors de write_state :
 * sans ça, un onglet ouvert garde une révision « à jour » en apparence et son
 * prochain enregistrement complet écrase (ou ressuscite) la modification.
 * Avec le bump, il reçoit un 409 et recharge — rien ne se perd en silence.
 */
function crm_bump_state_rev(): void
{
    try {
        db()->exec("INSERT INTO crm_settings (skey, svalue) VALUES ('state_rev', '1')
                    ON DUPLICATE KEY UPDATE svalue = CAST(svalue AS UNSIGNED) + 1");
    } catch (Throwable $e) { /* best-effort : ne bloque jamais l'écriture principale */ }
}

/** Motifs d'arrêt du parcours par défaut (repris côté front si l'admin n'en a pas défini). */
/* ==================================================================
 * LEADS SANS RÉPONSE
 *
 * Sur dix contacts, huit ne donnent jamais suite. Ils restaient à la
 * première étape indéfiniment et polluaient toutes les listes.
 *
 * La règle, volontairement unique et sans variante : premier e-mail à J0,
 * UNE relance du même message à J+7, clôture « Pas de réponse » à J+14.
 * Elle ne vise que les leads restés à la première étape.
 *
 * Note pour la suite : le projet avait retiré toute relance automatique à
 * la demande du métier. Celle-ci la rétablit dans un périmètre beaucoup
 * plus étroit — un seul envoi, un seul texte, une seule étape — et le
 * réglage permet de l'éteindre.
 * ================================================================== */

/** Colonnes de trace : quand la relance est partie, quand la clôture a eu lieu. */
/**
 * Modèles de message réutilisables (crm_msg_templates).
 *
 * Le but : informer TOUS les candidats d'un emplacement sans retaper le texte
 * à chaque fois. Un modèle appartient à UN canal — un texte d'e-mail ne fait
 * pas un bon SMS (160 caractères, pas de mise en forme), et proposer l'un pour
 * l'autre ne peut produire que des envois ratés.
 * Les modèles sont communs à l'équipe : une annonce d'ouverture doit sortir
 * dans les mêmes termes quel que soit le consultant qui l'envoie.
 */
function ensure_msg_templates_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS crm_msg_templates (
            id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            canal      VARCHAR(10)  NOT NULL DEFAULT 'email',
            name       VARCHAR(160) NOT NULL,
            subject    VARCHAR(255) NOT NULL DEFAULT '',
            body       TEXT NOT NULL,
            created_by VARCHAR(160) NOT NULL DEFAULT '',
            updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            INDEX idx_msgtpl_canal (canal)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) { /* la liste restera vide, l'envoi reste possible */ }
    // Liste « intelligente » de la fenêtre Écrire → SMS : le modèle servi le
    // plus récemment en tête (`used_at`), le nombre d'usages pour départager.
    foreach (['uses' => 'ADD COLUMN uses INT UNSIGNED NOT NULL DEFAULT 0', 'used_at' => 'ADD COLUMN used_at DATETIME NULL'] as $col => $ddl) {
        try {
            if (!db()->query("SHOW COLUMNS FROM crm_msg_templates LIKE '$col'")->fetch()) db()->exec("ALTER TABLE crm_msg_templates $ddl");
        } catch (Throwable $e) { /* sans la colonne, la liste reste triée par nom */ }
    }
}

/** Une ligne de modèle telle que la lit le navigateur. */
function msg_template_row(array $r): array
{
    return [
        'id' => (int) $r['id'], 'canal' => (string) $r['canal'], 'name' => (string) $r['name'],
        'subject' => (string) $r['subject'], 'body' => (string) $r['body'],
        'createdBy' => (string) $r['created_by'], 'updatedAt' => (string) $r['updated_at'],
        'uses' => (int) ($r['uses'] ?? 0), 'usedAt' => (string) ($r['used_at'] ?? ''),
    ];
}

function ensure_lead_silence_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    foreach ([
        'silence_relance_at' => 'ADD COLUMN silence_relance_at DATETIME NULL',
        'silence_closed_at'  => 'ADD COLUMN silence_closed_at  DATETIME NULL',
    ] as $col => $ddl) {
        try {
            $has = db()->query("SHOW COLUMNS FROM crm_candidates LIKE " . db()->quote($col))->fetch();
            if (!$has) db()->exec("ALTER TABLE crm_candidates $ddl");
        } catch (Throwable $e) { /* déjà là / droits : sans gravité */ }
    }
}

/** Les quatre réglages, avec leurs défauts. */
function lead_silence_cfg(): array
{
    $n = static function (string $k, int $def): int {
        $v = setting($k);
        return $v === null || trim((string) $v) === '' ? $def : max(1, min(365, (int) $v));
    };
    return [
        // Éteint par défaut : une mécanique qui clôture des dossiers ne
        // s'allume pas toute seule à la première mise à jour.
        'actif' => setting('lead_silence_on') === '1',
        'relance' => $n('lead_silence_relance', 7),
        'cloture' => $n('lead_silence_cloture', 14),
        'motif' => trim((string) (setting('lead_silence_motif') ?: 'Pas de réponse')),
        'prevenir' => setting('lead_silence_notify') !== '0',
    ];
}

/**
 * Un lead a-t-il donné signe de vie depuis son premier e-mail ?
 *
 * C'est la question qui compte : un automatisme qui clôture un candidat en
 * train de répondre ferait plus de dégâts que d'économies de temps. On
 * regarde donc large, et le moindre signe suffit.
 */
function lead_a_repondu(array $c, string $t0): bool
{
    $nom = (string) $c['name'];
    $mail = strtolower(trim((string) ($c['email'] ?? '')));
    try {
        // 1. Un message entrant, quel qu'en soit le contenu — mais APRÈS le
        //    premier e-mail (une minute de marge). Le message laissé sur la
        //    page franchise et les réponses des anciens formulaires Meta sont
        //    consignés en « entrant » juste AVANT l'accusé de réception :
        //    comptés, ils faisaient passer chaque lead pour un lead qui avait
        //    répondu, et la relance ne partait jamais.
        //    Un REBOND rattaché à la fiche (étiquette « Rebond ») compte aussi,
        //    volontairement : relancer une adresse refusée reviendrait encore,
        //    et clore le dossier « sans réponse » serait clore dans le doute.
        //    Il reste ouvert, en « Mail revenu » dans À traiter : un humain
        //    corrige l'adresse ou appelle.
        $st = db()->prepare("SELECT 1 FROM crm_messages WHERE prospect = ? AND direction = 'entrant'
                               AND created_at > DATE_ADD(?, INTERVAL 60 SECOND) LIMIT 1");
        $st->execute([$nom, $t0]);
        if ($st->fetch()) return true;
        // 2. Un questionnaire rempli, même partiellement : il a ouvert le lien.
        if ($mail !== '') {
            $st = db()->prepare('SELECT 1 FROM crm_form_answers WHERE email = ? LIMIT 1');
            $st->execute([$mail]);
            if ($st->fetch()) return true;
        }
        // 3. Un rendez-vous posé — quelqu'un l'a eu au bout du fil.
        $st = db()->prepare('SELECT 1 FROM crm_appointments WHERE prospect = ? LIMIT 1');
        $st->execute([$nom]);
        if ($st->fetch()) return true;
        // 4. Un rappel ouvert : le consultant a prévu d'y revenir. La
        //    mécanique s'efface devant sa décision.
        $st = db()->prepare("SELECT 1 FROM crm_reminders WHERE candidate = ? AND status = 'ouvert' LIMIT 1");
        $st->execute([$nom]);
        if ($st->fetch()) return true;
        // 5. Filet : n'importe quelle activité postérieure au premier e-mail
        //    (note, appel consigné…). Une minute de marge écarte l'écriture
        //    faite dans la même seconde que l'envoi.
        $act = trim((string) ($c['last_activity_at'] ?? ''));
        if ($act !== '' && strtotime($act) > strtotime($t0) + 60) return true;
    } catch (Throwable $e) { /* en cas de doute on considère qu'il a répondu */ return true; }
    return false;
}

/**
 * Le balayage. Idempotent : la relance laisse sa date sur la fiche, donc
 * appeler le cron dix fois par jour n'envoie pas dix messages.
 *
 * @return array{relances:int,clotures:int,candidats:array}
 */
function lead_silence_run(bool $dry = false): array
{
    $cfg = lead_silence_cfg();
    $out = ['relances' => 0, 'clotures' => 0, 'candidats' => []];
    if (!$cfg['actif']) return ['skipped' => 'disabled'] + $out;
    // Les deux paliers se comptent en JOURS : rejouer le balayage toutes les
    // cinq minutes ne trouverait rien de neuf et coûterait trois requêtes par
    // lead à chaque fois. Une passe par jour suffit — et le cron peut donc
    // tourner aussi souvent qu'on veut pour le reste (la boîte mail).
    // La simulation, elle, doit toujours répondre.
    if (!$dry && setting('lead_silence_last_run') === date('Y-m-d')) {
        return ['skipped' => 'already_ran'] + $out;
    }
    ensure_lead_silence_schema();
    try {
        // Uniquement les leads de la PREMIÈRE étape, ouverts, avec un e-mail.
        $cands = db()->query("SELECT * FROM crm_candidates
                               WHERE closed = 0 AND stage_idx = 0 AND email <> ''")->fetchAll() ?: [];
    } catch (Throwable $e) { return ['error' => 'unavailable'] + $out; }

    foreach ($cands as $c) {
        $nom = (string) $c['name'];
        // Le compte à rebours part de l'ENVOI du premier e-mail, pas de
        // l'encodage : un lead encodé un vendredi et contacté le lundi a
        // droit à ses sept jours pleins.
        try {
            $st = db()->prepare("SELECT MIN(created_at) FROM crm_messages
                                  WHERE prospect = ? AND direction = 'sortant' AND channel = 'email'");
            $st->execute([$nom]);
            $t0 = (string) ($st->fetchColumn() ?: '');
        } catch (Throwable $e) { continue; }
        if ($t0 === '') continue;                      // jamais contacté : rien à relancer
        if (lead_a_repondu($c, $t0)) continue;

        $jours = (int) floor((time() - strtotime($t0)) / 86400);

        // Clôture — on regarde d'abord le palier le plus avancé. Jamais sans
        // la relance : un lead déjà vieux de vingt jours quand la mécanique
        // s'allume (ou que l'entrant de la page franchise cesse de compter
        // comme réponse) reçoit d'abord SA relance, et n'est clôturé que
        // l'écart relance → clôture plus tard (au moins un jour). Sans cette
        // garde, tout l'arriéré partait aux Archives au premier passage, avec
        // une note « malgré une relance » qui n'avait jamais été envoyée.
        $relanceAt = trim((string) ($c['silence_relance_at'] ?? ''));
        $delai = max(1, $cfg['cloture'] - $cfg['relance']) * 86400;
        if ($jours >= $cfg['cloture'] && empty($c['silence_closed_at'])
            && $relanceAt !== '' && time() - strtotime($relanceAt) >= $delai) {
            if (!$dry) {
                try {
                    db()->prepare("UPDATE crm_candidates
                                      SET closed = 1, closure_reason = ?, closed_date = CURDATE(),
                                          closed_stage_idx = 0, closed_by = 'Automatique — sans réponse',
                                          silence_closed_at = NOW()
                                    WHERE id = ?")
                        ->execute([$cfg['motif'], (int) $c['id']]);
                    // Une note interne, pas un e-mail : le candidat n'a pas à
                    // être informé qu'on a cessé de l'attendre.
                    msg_create([
                        'prospect' => $nom, 'direction' => 'sortant', 'channel' => 'note',
                        'subject' => 'Dossier clôturé automatiquement — ' . $cfg['motif'],
                        'body' => "Aucun signe de vie {$jours} jours après le premier e-mail, malgré une relance. "
                            . "Le dossier part dans les Archives ; il se rouvre d'un clic.",
                    ], 'Automatique — sans réponse');
                    audit_log('lead_silence_closed', 'candidate', $nom, ['jours' => $jours]);
                } catch (Throwable $e) { error_log('lead_silence clôture: ' . $e->getMessage()); continue; }
            }
            $out['clotures']++;
            $out['candidats'][] = ['nom' => $nom, 'action' => 'cloture', 'jours' => $jours];
            continue;
        }

        // Relance — une seule, jamais deux.
        if ($jours >= $cfg['relance'] && empty($c['silence_relance_at'])) {
            if (!$dry) {
                if (!lead_silence_relancer($c)) continue;   // l'envoi a échoué : on retentera demain
                try {
                    db()->prepare('UPDATE crm_candidates SET silence_relance_at = NOW() WHERE id = ?')
                        ->execute([(int) $c['id']]);
                    audit_log('lead_silence_relance', 'candidate', $nom, ['jours' => $jours]);
                } catch (Throwable $e) { error_log('lead_silence marque: ' . $e->getMessage()); }
            }
            $out['relances']++;
            $out['candidats'][] = ['nom' => $nom, 'action' => 'relance', 'jours' => $jours];
        }
    }
    if (!$dry) { try { setting_put('lead_silence_last_run', date('Y-m-d')); } catch (Throwable $e) { /* sans gravité */ } }
    return $out;
}

/** Renvoie le message de la première étape, tel quel. */
function lead_silence_relancer(array $c): bool
{
    if (!smtp_configured()) return false;
    try {
        $etape = db()->query('SELECT name, email_subject, email_body FROM crm_stages ORDER BY position LIMIT 1')->fetch();
    } catch (Throwable $e) { return false; }
    if (!$etape) return false;
    $nom = (string) $c['name'];
    $first = trim(explode(' ', trim($nom))[0] ?? '');
    // Le MÊME e-mail, avec les mêmes variables résolues que la première fois.
    // Pas de second texte à écrire ni à maintenir — c'était la condition pour
    // que la mécanique reste simple. Les variables qui exigent un compte
    // ({mdp}, {lien_direct}) ne sont pas résolues ici : une relance ne doit
    // pas ouvrir un accès que le premier envoi n'avait pas ouvert.
    // Dans la langue du candidat : le modèle français est traduit avant que
    // les variables y soient placées. Pas de traduction disponible = pas de
    // relance (elle sera retentée au passage suivant) — on ne relance pas en
    // français quelqu'un qui lit le néerlandais.
    $lang = tr_lang($c['lang'] ?? candidate_lang($nom));
    $sujetFr = (string) $etape['email_subject'];
    $corpsFr = (string) $etape['email_body'];
    $etapeNom = (string) $etape['name'];
    if ($lang !== 'fr') {
        $sujetFr = tr_text(db(), $sujetFr, $lang);
        $corpsFr = tr_text(db(), $corpsFr, $lang);
        $etapeNom = tr_text(db(), $etapeNom, $lang);
        if (!tr_available(db(), (string) $etape['email_body'], $lang) || !tr_available(db(), (string) $etape['email_subject'], $lang)) {
            error_log("lead_silence_relancer: pas de traduction $lang pour $nom — relance reportée");
            return false;
        }
    }
    $vars = ['{prenom}' => $first, '{nom}' => $nom, '{etape}' => $etapeNom, '{zone}' => (string) ($c['zone'] ?? '')];
    // Le lien du questionnaire de l'étape, si le modèle le cite : un jeton
    // neuf, comme au premier envoi (sans lui, « {formulaire} » partait tel quel).
    if (strpos($corpsFr, '{formulaire}') !== false) {
        $vars['{formulaire}'] = form_mail_link(form_de_etape(db(), 0), (string) $c['email'], $nom);
        // Pas de lien possible : la ligne qui le portait disparaît plutôt que
        // de partir vide (« 👉 Compléter le formulaire : »).
        if ($vars['{formulaire}'] === '') $corpsFr = (string) preg_replace('/^.*\{formulaire\}.*\R?/mu', '', $corpsFr);
    }
    $sujet = strtr($sujetFr, $vars);
    $corps = strtr($corpsFr, $vars);
    if (trim($corps) === '') return false;
    // Une tentative précédente qui a échoué est effacée avant d'en refaire
    // une. Sans ça, un serveur d'envoi muet pendant trois semaines laissait
    // vingt lignes « échec » identiques dans la Messagerie — le bruit finit
    // par cacher le signal. Il en reste toujours UNE, la plus récente.
    try {
        db()->prepare("DELETE FROM crm_messages
                        WHERE prospect = ? AND direction = 'sortant' AND status = 'echec'
                          AND tags LIKE '%Sans réponse%'")->execute([$nom]);
    } catch (Throwable $e) { /* sans gravité */ }
    // msg_create envoie ET journalise dans la Messagerie, comme les rappels
    // d'étape : la relance se relit au même endroit que le reste.
    $r = msg_create([
        'prospect' => $nom, 'direction' => 'sortant', 'channel' => 'email',
        'to' => (string) $c['email'], 'subject' => $sujet, 'body' => $corps,
        'tags' => ['Relance', 'Sans réponse'], 'lang' => $lang,
    ], 'Relance automatique');
    return ($r['status'] ?? '') === 'envoye';
}

/** Découpage proposé tant que le métier n'en a pas défini un. */
function crm_default_phases(): array
{
    return [
        ['name' => 'Précontrat', 'color' => '#8d1d2c', 'start' => 0],
        ['name' => 'Contrat',    'color' => '#e38a3c', 'start' => 5],
        ['name' => 'Formation',  'color' => '#1a6629', 'start' => 9],
    ];
}

/**
 * Remet une liste de phases d'aplomb : noms non vides, couleurs hexadécimales,
 * départs entiers, tri par départ, pas deux phases au même départ, et la
 * première ramenée à l'étape 1 — sinon les premières étapes n'appartiendraient
 * à aucune phase. Le même invariant est appliqué côté navigateur
 * (normalizePhases) : il doit tenir même si l'écriture vient d'ailleurs.
 */
function crm_clean_phases(array $in): array
{
    $rows = [];
    foreach (array_slice($in, 0, 20) as $p) {
        if (!is_array($p)) continue;
        $name = mb_substr(trim((string) ($p['name'] ?? '')), 0, 60);
        if ($name === '') continue;
        $color = strtolower(trim((string) ($p['color'] ?? '')));
        if (preg_match('/^#[0-9a-f]{3}$/', $color)) $color = '#' . $color[1] . $color[1] . $color[2] . $color[2] . $color[3] . $color[3];
        if (!preg_match('/^#[0-9a-f]{6}$/', $color)) $color = '#8a847c';
        $rows[] = ['name' => $name, 'color' => $color, 'start' => max(0, (int) ($p['start'] ?? 0))];
    }
    usort($rows, fn ($a, $b) => $a['start'] <=> $b['start']);
    $out = [];
    $vus = [];
    foreach ($rows as $r) {
        if (in_array($r['start'], $vus, true)) continue;
        $vus[] = $r['start'];
        $out[] = $r;
    }
    if ($out) $out[0]['start'] = 0;
    return $out;
}

function crm_default_closure_reasons(): array
{
    return [
        'Parcours abouti — boutique ouverte',
        'Financement refusé',
        'Apport insuffisant',
        'Candidat non retenu',
        'Désistement du candidat',
        'Injoignable / sans réponse',
        'Projet reporté',
        'Zone indisponible',
        'Autre',
    ];
}

/** Non-secret view of the settings the UI needs. */
function settings_public(): array
{
    return [
        'aiConfigured'   => ai_key() !== null,
        'aiModel'        => ai_model(),
        'notePolishPrompt' => note_polish_prompt(),
        'followupDefaults' => followup_defaults(),
        'gcalConfigured' => gcal_configured(),
        'gcalCalendarId' => setting('google_calendar_id'),
        'gcalPushReminders' => setting('gcal_push_reminders') !== '0',
        'gcalCalendarId2' => setting('google_calendar_id_2') ?: '',
        'gcalServiceEmail' => (function () {
            $j = setting('google_service_account_json');
            $d = $j ? json_decode((string) $j, true) : null;
            return is_array($d) ? (string) ($d['client_email'] ?? '') : '';
        })(),
        'apptLocations'  => (function () {
            $j = setting('appt_locations');
            $d = $j ? json_decode((string) $j, true) : null;
            $out = [];
            if (is_array($d)) foreach ($d as $it) {
                if (is_string($it)) { $a = trim($it); if ($a !== '') $out[] = ['label' => '', 'address' => $a]; }
                elseif (is_array($it)) {
                    $label = trim((string) ($it['label'] ?? '')); $addr = trim((string) ($it['address'] ?? ''));
                    if ($label !== '' || $addr !== '') $out[] = [
                        'label' => $label, 'address' => $addr,
                        // Responsable du site : nom + coordonnées, pour les
                        // variables {responsable_site}, {tel_…}, {email_…}.
                        'manager'      => trim((string) ($it['manager'] ?? '')),
                        'managerPhone' => trim((string) ($it['managerPhone'] ?? '')),
                        'managerEmail' => trim((string) ($it['managerEmail'] ?? '')),
                    ];
                }
            }
            return $out;
        })(),
        'docLayout'      => setting('doc_layout') ?: '',
        'docBreakChapters'    => setting('doc_break_chapters') === '1',
        'docBreakSubchapters' => setting('doc_break_subchapters') === '1',
        'mailLayout'     => setting('mail_layout') ?: '',
        'mailLayoutDefault' => default_mail_layout(),
        'mailHtml'       => mail_html_enabled(),
        'siteUrl'        => setting('site_url') ?: '',
        // Copie cachée de TOUS les envois — jamais réglée = valeur par défaut.
        'mailBcc'        => setting('mail_bcc') ?? MAIL_BCC_DEFAULT,
        // Confirmation d'un rendez-vous retenu dans un questionnaire.
        'rdvConfirmEmail'    => setting('rdv_confirm_email') !== '0',
        'rdvConfirmSms'      => setting('rdv_confirm_sms') === '1',
        'rdvConfirmWhatsapp' => setting('rdv_confirm_whatsapp') === '1',
        'rdvConfirmSubject'  => setting('rdv_confirm_subject') ?: '',
        'rdvConfirmBody'     => setting('rdv_confirm_body') ?: '',
        'rdvConfirmSmsBody'  => setting('rdv_confirm_sms_body') ?: '',
        'mapsApiKey'     => setting('maps_api_key') ?: '',
        'apptColors'     => (function () {
            $j = setting('appt_colors');
            $d = $j ? json_decode((string) $j, true) : null;
            $out = [];
            if (is_array($d)) foreach ($d as $k => $v) { if ((int) $v >= 1 && (int) $v <= 11) $out[(string) $k] = (int) $v; }
            return (object) $out;
        })(),
        // e-mails automatiques déclenchés par le formulaire de la page franchise
        'leadMailEnabled' => setting('lead_mail_enabled') !== '0',
        'leadMailTo'      => setting('lead_mail_to') ?: 'franchise@atelierby.be',
        'leadAckSubject'  => setting('lead_ack_subject') ?: '',
        'leadAckBody'     => setting('lead_ack_body') ?: '',
        'leadNotifySubject' => setting('lead_notify_subject') ?: '',
        'leadNotifyBody'  => setting('lead_notify_body') ?: '',
        // contenus de la landing (null = contenu par défaut du site)
        'landingOffer'   => (function () { $v = setting('landing_offer'); $d = $v ? json_decode($v, true) : null; return is_array($d) ? $d : null; })(),
        'landingNumbers' => (function () { $v = setting('landing_numbers'); $d = $v ? json_decode($v, true) : null; return is_array($d) ? $d : null; })(),
        'landingTeam'    => (function () { $v = setting('landing_team'); $d = $v ? json_decode($v, true) : null; return is_array($d) ? $d : null; })(),
        // campagnes publicitaires (montant, prestataire, emplacements) pour l'analyse du coût de recrutement
        // espace candidat : sections visibles + contact du tableau de bord
        'portalSections' => [
            'videos'    => setting('portal_sec_videos') !== '0',
            'badges'    => setting('portal_sec_badges') !== '0',
            'documents' => setting('portal_sec_documents') !== '0',
            'map'       => setting('portal_sec_map') !== '0',
            'investors' => setting('portal_sec_investors') !== '0',
            'agenda'    => setting('portal_sec_agenda') !== '0',
        ],
        // Étape du parcours à partir de laquelle l'espace candidat s'ouvre au Niveau 2.
        'portalN2Stage'  => (int) (setting('portal_n2_stage') ?? 3),
        // Notification interne quand un candidat valide un micro-module.
        'formNotifySubject' => setting('form_notify_subject') ?: '',
        'formNotifyBody'    => setting('form_notify_body') ?: '',
        'portalContactEmail' => setting('portal_contact_email') ?: '',
        'portalWhatsapp'     => setting('portal_whatsapp') ?: '',
        'smtpConfigured' => smtp_configured(),
        // SMS : on expose l'identifiant et l'expéditeur (utiles à l'écran), et
        // seulement le FAIT qu'un jeton existe. Le jeton lui-même ne sort pas.
        'smsConfigured' => sms_configured(),
        'smsFrom'          => (string) (setting('smsapi_from') ?? ''),
        'smsHasToken'      => trim((string) setting('smsapi_token')) !== '',
        // Plateforme SMSAPI : « com » (international) ou « pl » (Pologne).
        'smsRegion'        => strtolower(trim((string) (setting('smsapi_region') ?: 'com'))),
        // Le SMS du premier e-mail (lib/sms.php) : le texte qui part vraiment.
        'smsDossierBody'   => sms_premier_modele(db()),
        'smsPremierAuto'   => setting('sms_premier_auto') !== '0',
        'smsPremierMoi'    => sms_premier_moi(db()),
        'smsBcc'           => sms_bcc(),
        'smsReponses'      => setting('sms_reponses') === '1',
        'smsReponseFrom'   => (string) (setting('sms_reponse_from') ?? ''),
        'smsReponseUrl'    => sms_reponse_url(),
        'smsReponseDernier' => (string) (setting('sms_reponse_dernier') ?? ''),
        // Accusés de réception des SMS : actifs dès que le CRM connaît son adresse publique.
        'smsSuivi'         => sms_suivi_url(db()) !== '',
        'smsStatutDernier' => (string) (setting('sms_statut_dernier') ?? ''),
        'smsDossierDefault' => SMS_PREMIER_DEFAUT,
        'smtpHost'       => setting('smtp_host'),
        'smtpPort'       => setting('smtp_port'),
        'smtpUser'       => setting('smtp_user'),
        'smtpFrom'       => setting('smtp_from'),
        'smtpFromName'   => setting('smtp_from_name'),
        'smtpSecure'     => setting('smtp_secure') ?: 'tls',
        'recruiterEmail' => setting('recruiter_email') ?: 'franchise@atelierby.be',
        'brandRepEmail'  => setting('brand_rep_email') ?: '',
        'brandRepName'   => setting('brand_rep_name') ?: '',
        'imapAvailable'  => function_exists('imap_open'),
        'imapEnabled'    => setting('imap_enabled') === '1',
        'imapConfigured' => imap_configured(),
        'imapHost'       => setting('imap_host'),
        'imapPort'       => setting('imap_port'),
        'imapUser'       => setting('imap_user'),
        // Actualisation automatique de la boîte mail (secondes ; défaut 10).
        'mailPollSeconds' => (int) (setting('mail_poll_seconds') ?: 10),
        'costFixed'      => (float) (setting('cost_fixed') ?: 0),
        'costSignature'  => (float) (setting('cost_signature') ?: 0),
        'costAds'        => (float) (setting('cost_ads') ?: 0),
        'costFairs'      => (float) (setting('cost_fairs') ?: 0),
        // Motifs d'arrêt du parcours candidat, paramétrables (défaut si non renseigné).
        'closureReasons' => (function () {
            $v = setting('closure_reasons');
            $d = $v ? json_decode((string) $v, true) : null;
            $out = [];
            if (is_array($d)) foreach ($d as $r) { $r = trim((string) $r); if ($r !== '') $out[] = $r; }
            return $out ?: crm_default_closure_reasons();
        })(),
        // Phases du parcours : des tranches d'étapes nommées et colorées.
        // Une phase ne porte que son DÉBUT ; sa fin est le début de la
        // suivante, donc ni trou ni chevauchement possible quand les étapes
        // sont réorganisées. Liste absente = découpage proposé par défaut ;
        // liste vide explicite = phases éteintes, ce qui est un choix valable.
        'phases' => (function () {
            $v = setting('stage_phases');
            if ($v === null || $v === '') return crm_default_phases();
            $d = json_decode((string) $v, true);
            if (!is_array($d)) return crm_default_phases();
            return crm_clean_phases($d);
        })(),
        // Leads sans réponse : une relance puis une clôture, ou rien.
        'leadSilence' => (function () {
            $c = lead_silence_cfg();
            return ['on' => $c['actif'], 'relance' => $c['relance'], 'cloture' => $c['cloture'], 'motif' => $c['motif'], 'notify' => $c['prevenir']];
        })(),
        'dsConfigured'   => docusign_configured(),
        'dsIntegrationKey' => setting('docusign_integration_key') ?: '',
        'dsUserId'       => setting('docusign_user_id') ?: '',
        'dsAccountId'    => setting('docusign_account_id') ?: '',
        'dsBaseUri'      => setting('docusign_base_uri') ?: '',
        'dsAuthBase'     => setting('docusign_auth_base') ?: 'account-d.docusign.com',
        'dsConsentUrl'   => docusign_consent_url(),
        'dsRedirectUri'  => docusign_redirect_uri(),
        'pushAvailable'  => function_exists('openssl_pkey_new'),
        'cronToken'      => push_cron_token(),
        // Formulaires Facebook / Instagram (Meta Lead Ads). Les secrets ne
        // repartent jamais vers le navigateur : on dit seulement s'ils sont là.
        'metaAppId'        => (string) setting('meta_app_id'),
        'metaPageId'       => (string) setting('meta_page_id'),
        'metaAppSecretSet' => trim((string) setting('meta_app_secret')) !== '',
        'metaPageTokenSet' => trim((string) setting('meta_page_token')) !== '',
        'metaVerifyToken'  => meta_verify_token(),
        'metaCallbackUrl'  => meta_callback_url(),
        // Auto = rien d'enregistré : l'adresse affichée n'est qu'une
        // proposition. Figée = saisie à la main, ou retenue par un
        // « Connecter et tester » réussi — la seule que le rattrapage utilise.
        'metaCallbackAuto' => meta_callback_stored() === '',
        'metaCallbackFrozen' => meta_callback_stored() !== '',
        'metaConfigured'   => meta_configured(),
        // Langue et emplacement par formulaire ({id: {lang, oppId}}) ; objet
        // vide = tous les formulaires suivent Meta, sans emplacement.
        'metaForms'        => (object) meta_forms_cfg(),
        'metaLastSync'     => (string) setting('meta_sync_last'),
        // Rattrapage horaire démarré (date) ou en attente de l'historique
        // (null) ; première connexion réussie, d'où il partira de lui-même.
        'metaCronOuvert'   => meta_cron_ouvert(),
        'metaConnecteLe'   => (string) setting('meta_connecte_le'),
        // Connexion partagée avec Social & Ads (table meta_connexion).
        'metaPartage'      => meta_connexion_etat(),
        // Bilan du dernier rattrapage horaire (null = jamais passé).
        'metaCronResult'   => (function () {
            $v = setting('meta_cron_result');
            $d = $v ? json_decode((string) $v, true) : null;
            return is_array($d) ? $d : null;
        })(),
        // Dernier passage du cron (/cron/fetch) : un cron arrêté ne se voit
        // nulle part ailleurs — ni relève, ni relances, ni rattrapage Meta.
        'cronLastRun'      => (string) setting('cron_last_run'),
    ];
}

/* ---- Formulaires Facebook / Instagram (Meta Lead Ads) ----
 * Le webhook et la création des candidats vivent dans l'API de la page
 * franchise (même chemin qu'une demande du site). Ici : les réglages, la
 * connexion (abonnements Meta), le rattrapage et le journal. */

/** Jeton que Meta renvoie pour vérifier l'adresse de rappel (généré une fois). */
function meta_verify_token(): string
{
    $t = setting('meta_verify_token');
    if (!$t) { $t = 'atelierby-' . bin2hex(random_bytes(12)); setting_put('meta_verify_token', $t); }
    return $t;
}
/** Adresse de rappel à donner à Meta : enregistrée (saisie ou figée), sinon PROPOSÉE d'après celle que l'API franchise a retenue d'elle-même. */
function meta_callback_url(): string
{
    $m = meta_callback_stored();
    if ($m !== '') return $m;
    $base = trim((string) setting('franchise_api_url'));
    return $base !== '' ? rtrim($base, '/') . '/meta/leads' : '';
}
/**
 * Adresse de rappel ENREGISTRÉE : saisie à la main, ou figée par un
 * « Connecter et tester » réussi (Meta l'a vérifiée). C'est la seule qu'on
 * appelle avec le jeton du cron — la proposition automatique, elle, vient
 * d'un en-tête Host que n'importe qui peut forger sur l'API franchise.
 */
function meta_callback_stored(): string
{
    return trim((string) setting('meta_callback_url'));
}
/**
 * Avant de donner à Meta l'adresse PROPOSÉE (et d'y envoyer plus tard le
 * jeton du cron), on exige : https, un vrai nom de domaine (pas une IP) et le
 * même domaine que le CRM — franchise.atelierby.be ↔ crm.atelierby.be.
 * Renvoie la raison du refus, ou null si l'adresse passe.
 */
function meta_callback_refus(string $cb): ?string
{
    $p = parse_url($cb);
    if (!is_array($p) || strtolower((string) ($p['scheme'] ?? '')) !== 'https') return "elle n'est pas en https";
    $h = strtolower((string) ($p['host'] ?? ''));
    if ($h === '' || $h[0] === '[' || filter_var($h, FILTER_VALIDATE_IP) || !str_contains($h, '.')) return 'elle ne désigne pas un nom de domaine';
    // Hôte de la requête du CRM, sans le port.
    $crm = strtolower(preg_replace('/:\d+$/', '', trim((string) ($_SERVER['HTTP_HOST'] ?? ''))));
    if ($crm === '' || $crm[0] === '[' || filter_var($crm, FILTER_VALIDATE_IP) || !str_contains($crm, '.')) {
        return "le CRM n'est pas ouvert sous un nom de domaine, impossible de comparer";
    }
    $dom = fn (string $x): string => implode('.', array_slice(explode('.', $x), -2));
    if ($dom($h) !== $dom($crm)) return "son domaine ($h) n'est pas celui du CRM ($crm)";
    return null;
}

/* ---- Connexion Meta partagée (table meta_connexion) ----
 * Client, oct. 2026 : « copier les connexions Meta du CRM vers Social & Ads
 * (ou les mettre dans une table spécifique de la base) » — choix : une table
 * commune, la MÊME application Meta, les webhooks relayés. Le CRM, la page
 * franchise, le BO et Social & Ads partagent atelierby_db : `meta_connexion`
 * est leur point de rencontre (une ligne par clé). Le CRM y PUBLIE sa
 * connexion à chaque enregistrement du bloc Meta et à chaque « Connecter et
 * tester » — jeton de l'utilisateur système compris, qu'il ne gardait pas (il
 * n'en tirait que le jeton de la Page, qui ne suffit pas à Social & Ads :
 * Pages des boutiques, comptes publicitaires). Social & Ads la lit quand ses
 * propres champs sont vides, et y inscrit l'adresse de son webhook
 * (`relais_social`) : une application Meta n'a qu'UNE adresse de rappel pour
 * les Pages — celle de l'API franchise, qui lui relaie ce qui le concerne
 * (`fl_meta_relayer`, résultat dans `relais_dernier`).
 * Clés : app_id, app_secret*, system_token*, system_token_type,
 * system_token_expire, page_id, page_token*, verify_token*, webhook_url,
 * graph_version (* = secret : jamais renvoyé au navigateur). */
function meta_connexion_schema(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        db()->exec("CREATE TABLE IF NOT EXISTS meta_connexion (
            cle VARCHAR(48) NOT NULL PRIMARY KEY,
            valeur TEXT NOT NULL,
            secret TINYINT(1) NOT NULL DEFAULT 0,
            source VARCHAR(32) NOT NULL DEFAULT '',
            maj_le DATETIME NOT NULL,
            par VARCHAR(120) NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        return $ok = true;
    } catch (Throwable $e) { error_log('meta_connexion: ' . $e->getMessage()); return $ok = false; }
}
/** Écrit une clé de la connexion partagée ; date et auteur ne bougent que si la valeur change. */
function meta_connexion_put(string $cle, string $valeur, bool $secret = false): void
{
    if (!meta_connexion_schema()) return;
    $par = '';
    try { $par = (string) (crm_current_user()['name'] ?? ''); } catch (Throwable $e) { }
    try {
        // MySQL applique les affectations dans l'ordre : date et auteur sont
        // comparés à l'ANCIENNE valeur, avant qu'elle ne soit remplacée.
        db()->prepare("INSERT INTO meta_connexion (cle, valeur, secret, source, maj_le, par) VALUES (?, ?, ?, 'crm', NOW(), ?)
            ON DUPLICATE KEY UPDATE maj_le = IF(valeur <=> VALUES(valeur), maj_le, VALUES(maj_le)),
                par = IF(valeur <=> VALUES(valeur), par, VALUES(par)),
                valeur = VALUES(valeur), secret = VALUES(secret), source = VALUES(source)")
            ->execute([$cle, $valeur, $secret ? 1 : 0, $par !== '' ? mb_substr($par, 0, 120) : null]);
    } catch (Throwable $e) { error_log("meta_connexion $cle: " . $e->getMessage()); }
}
/** Une ligne de la connexion partagée (valeur, date), ou null. */
function meta_connexion_get(string $cle): ?array
{
    if (!meta_connexion_schema()) return null;
    try {
        $st = db()->prepare('SELECT valeur, maj_le, source FROM meta_connexion WHERE cle = ?');
        $st->execute([$cle]);
        $r = $st->fetch();
        return $r ?: null;
    } catch (Throwable $e) { return null; }
}
/**
 * Publie les réglages du bloc Meta. Le jeton de la Page n'en fait pas partie :
 * avant « Connecter et tester », le champ « Jeton » porte le plus souvent
 * celui d'un utilisateur — c'est la connexion qui publie chaque jeton sous son
 * vrai nom. Une clé secrète vide n'efface rien (comme l'écran).
 */
function meta_connexion_publier(): void
{
    meta_connexion_put('app_id', (string) setting('meta_app_id'));
    $secret = trim((string) setting('meta_app_secret'));
    if ($secret !== '') meta_connexion_put('app_secret', $secret, true);
    meta_connexion_put('page_id', (string) setting('meta_page_id'));
    meta_connexion_put('verify_token', meta_verify_token(), true);
    meta_connexion_put('webhook_url', meta_callback_stored());
    meta_connexion_put('graph_version', META_GRAPH_VERSION);
}
/**
 * Reprise UNE fois de la connexion existante. Après un « Connecter et
 * tester » réussi (`meta_connecte_le`), le jeton gardé est celui de la Page :
 * il est publié comme tel. Le jeton de l'utilisateur système, lui, n'a jamais
 * été gardé : il faudra le recoller (l'écran le dit).
 */
function crm_meta_connexion_2026_10(): void
{
    if (setting('meta_connexion_2026_10') !== null || !meta_connexion_schema()) return;
    setting_put('meta_connexion_2026_10', date('Y-m-d H:i:s'));
    if (trim((string) setting('meta_app_id')) === '' && trim((string) setting('meta_page_id')) === '') return;
    meta_connexion_publier();
    $pt = trim((string) setting('meta_page_token'));
    if ($pt !== '' && setting('meta_connecte_le') !== null) meta_connexion_put('page_token', $pt, true);
}
/**
 * La connexion Meta de Social & Ads (sa table `social_parametre`, même base,
 * valeurs en JSON) — lue, jamais écrite. Client, oct. 2026 : son application
 * marchait quand celle du CRM était bloquée par Meta ; « Reprendre la
 * connexion de Social & Ads » la copie ici. null = module absent ou connexion
 * incomplète (application, clé secrète et jeton de l'utilisateur système exigés).
 */
function meta_social_connexion(): ?array
{
    try {
        $v = [];
        foreach (db()->query("SELECT cle, valeur FROM social_parametre WHERE cle IN ('meta_app_id', 'meta_app_secret', 'meta_system_token', 'meta_verify_token')") as $r) {
            $d = json_decode((string) $r['valeur'], true);
            $v[(string) $r['cle']] = trim(is_scalar($d) ? (string) $d : '');
        }
    } catch (Throwable $e) { return null; }
    $c = ['appId' => preg_replace('/\D/', '', $v['meta_app_id'] ?? ''), 'appSecret' => $v['meta_app_secret'] ?? '', 'systemToken' => $v['meta_system_token'] ?? ''];
    return in_array('', $c, true) ? null : $c;
}
/** La connexion gardée avant la reprise de celle de Social & Ads (« Revenir à l'application précédente »), ou null. */
function meta_avant_social(): ?array
{
    $d = json_decode((string) setting('meta_avant_social'), true);
    return is_array($d) && !empty($d['at']) ? $d : null;
}

/** Pour l'écran : ce que Social & Ads peut reprendre, et le dernier relais — jamais un secret. */
function meta_connexion_etat(): array
{
    $sys = meta_connexion_get('system_token');
    $type = meta_connexion_get('system_token_type');
    $exp = meta_connexion_get('system_token_expire');
    $relais = meta_connexion_get('relais_social');
    $dernier = meta_connexion_get('relais_dernier');
    $d = $dernier ? json_decode((string) $dernier['valeur'], true) : null;
    return [
        'systemToken' => $sys !== null && trim((string) $sys['valeur']) !== '',
        'systemTokenLe' => $sys ? (string) $sys['maj_le'] : '',
        'systemTokenType' => $type ? (string) $type['valeur'] : '',
        'systemTokenExpire' => $exp ? (string) $exp['valeur'] : '',
        'relaisSocial' => $relais ? (string) $relais['valeur'] : '',
        'relaisDernier' => is_array($d) ? $d : null,
        // Application de Social & Ads (son ID seulement) et celle gardée avant de la reprendre.
        'socialAppId' => ($soc = meta_social_connexion()) ? $soc['appId'] : '',
        'avant' => ($av = meta_avant_social()) ? ['appId' => (string) ($av['appId'] ?? ''), 'at' => (string) $av['at'], 'par' => (string) ($av['par'] ?? '')] : null,
    ];
}
/**
 * L'adresse publique du CRM (« https://crm.atelierby.be/crm »), retenue pour
 * l'API de la page franchise : elle en tire le lien vers la fiche
 * (#candidat=…) de la notification d'un nouveau lead. Apprise UNIQUEMENT
 * d'une requête authentifiée — un Host forgé par un inconnu ne doit pas
 * pouvoir détourner ce lien —, en https et sur un vrai nom de domaine.
 */
function crm_retenir_url_publique(): void
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    if (!$https) return;
    $host = strtolower(trim((string) ($_SERVER['HTTP_HOST'] ?? '')));
    // Nom à points (localhost et [::1] écartés d'office), port facultatif.
    if (!preg_match('/^([a-z0-9-]+(?:\.[a-z0-9-]+)+)(:\d{1,5})?$/', $host, $h)) return;
    // Ni IP, ni « *.localhost » (boucle locale, comme côté API franchise).
    if (filter_var($h[1], FILTER_VALIDATE_IP) || str_ends_with($h[1], '.localhost')) return;
    // Ce qui précède « /api » : le CRM vit sous /crm/, son API sous /crm/api/.
    $chemin = (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
    if (!preg_match('#^(.*)/api(?:/|$)#', $chemin, $m)) return;
    $url = 'https://' . $host . rtrim($m[1], '/');
    if (setting('crm_public_url') === $url) return;
    try { setting_put('crm_public_url', $url); } catch (Throwable $e) { /* sans gravité */ }
}
/**
 * Colonnes du journal venues avec la relecture (`reponses`, `lecteur_v`).
 * L'API franchise les crée à son premier lead ; le CRM aussi, sinon la
 * relecture ne voyait rien à faire — et ne se lançait donc jamais pour les
 * créer. Table absente (Meta jamais branché) : rien.
 */
/**
 * Leads → « Réponses & tri » (client, oct. 2026, maquette A : « un tableau avec
 * tous les leads et les réponses aux questions du form, pour les classer en
 * prospect formule 3 ou à recontacter »). Chaque formulaire Facebook franchise
 * (FR comme NL) pose les trois MÊMES questions ; leurs réponses arrivent en
 * clés Meta (« je_souhaite_d’abord_échanger_avec_l’équipe… »). On les ramène à
 * des codes communs :
 *   d (démarche)  : bientot · echanger · reflexion · rien
 *   i (investir)  : pret · cond · tard · non
 *   m (motivation): creer · local · concept · decouvrir
 * Un formulaire qui ne pose aucune des trois (recrutement B2B…) ne donne rien.
 */
function lead_reponses_norm(array $reps): array
{
    $n = ['d' => '', 'i' => '', 'm' => '', 'cp' => '', 'brut' => []];
    foreach ($reps as $q) {
        $lab = trim((string) ($q['label'] ?? ''));
        $val = trim(str_replace('_', ' ', (string) ($q['valeur'] ?? '')));
        if ($lab === '' || $val === '') continue;
        $l = mb_strtolower($lab, 'UTF-8');
        $v = mb_strtolower($val, 'UTF-8');
        $k = '';
        if (preg_match('/démarche|entrepreneuri|ondernemers|waar sta je|où en êtes/u', $l)) {
            $k = 'd';
            $c = preg_match('/pas encore|geen concreet|nog geen|no concrete|not yet/u', $v) ? 'rien'
               : (preg_match('/démarrer|starten|prochains mois|komende maanden|coming months/u', $v) ? 'bientot'
               : (preg_match('/échanger|kennismaken|team|équipe/u', $v) ? 'echanger'
               : (preg_match('/réflexion|ontwikkeling|reflect|objectifs/u', $v) ? 'reflexion' : '')));
        } elseif (preg_match('/investir|investeren|invest/u', $l)) {
            $k = 'i';
            $c = preg_match('/^(non|nee|no)\b/u', $v) ? 'non'
               : (preg_match('/pas dans l|pas tout de suite|niet onmiddellijk|not immediately|pas maintenant/u', $v) ? 'tard'
               : (preg_match('/conditions|voorwaarden/u', $v) ? 'cond'
               : (preg_match('/prêt|klaar|ready|concrè|concreet/u', $v) ? 'pret'
               : (preg_match('/^(oui|ja|yes)\b/u', $v) ? 'cond' : ''))));
        } elseif (preg_match('/motiv/u', $l)) {
            $k = 'm';
            $c = preg_match('/découvrir|ontdekken|discover/u', $v) ? 'decouvrir'
               : (preg_match('/créer|eigen onderneming|own business|propre entreprise/u', $v) ? 'creer'
               : (preg_match('/local|lokale|région|regio/u', $v) ? 'local'
               : (preg_match('/concept|rejoindre|aansluiten|bestaand/u', $v) ? 'concept' : '')));
        } elseif (preg_match('/code postal|postcode|zip|postal/u', $l)) {
            if ($n['cp'] === '') $n['cp'] = mb_substr($val, 0, 12);
            continue;
        } else continue;
        if ($c !== '' && $n[$k] === '') { $n[$k] = $c; $n['brut'][$k] = [$lab, mb_strtoupper(mb_substr($val, 0, 1)) . mb_substr($val, 1)]; }
    }
    return $n;
}

/** Par adresse : les réponses Facebook (la plus récente l'emporte, question par
 *  question) et celles du questionnaire du CRM qui comptent pour la formule. */
function leads_reponses(): array
{
    $out = [];
    try {
        if (db()->query("SHOW TABLES LIKE 'fl_meta_leads'")->fetch()) {
            meta_journal_colonnes();
            $st = db()->query("SELECT LOWER(TRIM(email)) AS e, form_name, COALESCE(created_time, received_at) AS at, reponses
                                 FROM fl_meta_leads
                                WHERE email IS NOT NULL AND email <> '' AND reponses IS NOT NULL AND reponses <> '[]' AND status <> 'efface'
                                ORDER BY COALESCE(created_time, received_at) ASC");
            foreach ($st as $r) {
                $n = lead_reponses_norm((array) json_decode((string) $r['reponses'], true));
                if ($n['d'] === '' && $n['i'] === '' && $n['m'] === '') continue;
                $e = (string) $r['e'];
                $p = $out[$e] ?? ['email' => $e, 'd' => '', 'i' => '', 'm' => '', 'cp' => '', 'brut' => []];
                foreach (['d', 'i', 'm', 'cp'] as $k) if ($n[$k] !== '') $p[$k] = $n[$k];
                $p['brut'] = array_merge($p['brut'], $n['brut']);
                $p['form'] = (string) $r['form_name'];
                $p['at'] = (string) $r['at'];
                $out[$e] = $p;
            }
        }
    } catch (Throwable $e) { error_log('leads_reponses meta: ' . $e->getMessage()); }
    try {
        ensure_forms_schema();
        $cles = [];
        foreach (db()->query("SELECT id, label FROM crm_form_fields") as $f) {
            $l = mb_strtolower((string) $f['label'], 'UTF-8');
            $k = str_contains($l, 'fonds propres') ? 'fonds' : (str_contains($l, 'propriétaire de votre logement') ? 'proprio'
               : (str_contains($l, 'quelle échéance') ? 'echeance' : (str_contains($l, 'activité principale') ? 'activite' : '')));
            if ($k !== '') $cles[(int) $f['id']] = $k;
        }
        if ($cles) {
            $st = db()->query('SELECT LOWER(TRIM(email)) AS e, field_id, value, submitted_at FROM crm_form_answers
                                WHERE field_id IN (' . implode(',', array_keys($cles)) . ') ORDER BY submitted_at ASC');
            foreach ($st as $a) {
                $e = (string) $a['e'];
                if ($e === '') continue;
                $p = $out[$e] ?? ['email' => $e, 'd' => '', 'i' => '', 'm' => '', 'cp' => '', 'brut' => []];
                $v = trim((string) $a['value']);
                if ($v !== '') { $p[$cles[(int) $a['field_id']]] = mb_substr($v, 0, 60); $p['questAt'] = (string) $a['submitted_at']; }
                $out[$e] = $p;
            }
        }
    } catch (Throwable $e) { error_log('leads_reponses questionnaire: ' . $e->getMessage()); }
    return array_values($out);
}

function meta_journal_colonnes(): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    try {
        if (!db()->query("SHOW TABLES LIKE 'fl_meta_leads'")->fetch()) return;
        foreach (['reponses' => 'MEDIUMTEXT NULL', 'lecteur_v' => 'TINYINT UNSIGNED NULL'] as $col => $def) {
            if (!db()->query("SHOW COLUMNS FROM fl_meta_leads LIKE '$col'")->fetch()) db()->exec("ALTER TABLE fl_meta_leads ADD COLUMN $col $def");
        }
    } catch (Throwable $e) { error_log('fl_meta_leads colonnes: ' . $e->getMessage()); }
}
/**
 * Leads à relire chez Meta (réponses jamais gardées, ou « sans e-mail » lu
 * par une lecture plus ancienne que META_LECTEUR_V) — même règle que
 * fl_meta_a_relire() côté API franchise. 0 si le journal n'a pas les colonnes.
 */
function meta_a_relire(): int
{
    meta_journal_colonnes();
    $base = "(reponses IS NULL AND status IN ('sans_email', 'ok', 'existant'))";
    try {
        return (int) db()->query("SELECT COUNT(*) FROM fl_meta_leads WHERE ($base OR (status = 'sans_email' AND COALESCE(lecteur_v, 0) < " . (int) META_LECTEUR_V . '))')->fetchColumn();
    } catch (Throwable $e) {
        try { return (int) db()->query("SELECT COUNT(*) FROM fl_meta_leads WHERE $base")->fetchColumn(); } catch (Throwable $e2) { return 0; }
    }
}
/**
 * Leads EN ATTENTE au journal (formulaire non validé : pas de fiche), par
 * formulaire : {formId: {n, nom}}. Table absente : [].
 *
 * @return array<string, array{n: int, nom: string}>
 */
function meta_en_attente(): array
{
    try {
        if (!db()->query("SHOW TABLES LIKE 'fl_meta_leads'")->fetch()) return [];
        $out = [];
        foreach (db()->query("SELECT form_id, COUNT(*) AS n, MAX(form_name) AS nom FROM fl_meta_leads
                               WHERE status = 'attente' AND form_id IS NOT NULL AND form_id <> '' GROUP BY form_id")->fetchAll() as $r) {
            $out[(string) $r['form_id']] = ['n' => (int) $r['n'], 'nom' => (string) ($r['nom'] ?? '')];
        }
        return $out;
    } catch (Throwable $e) { return []; }
}
/** Leads en attente dont le formulaire est validé depuis : à transformer en fiches (fl_meta_attente). */
function meta_attente_validee(): int
{
    $cfg = meta_forms_cfg();
    $n = 0;
    foreach (meta_en_attente() as $id => $a) if (isset($cfg[(string) $id])) $n += $a['n'];
    return $n;
}
/**
 * Fait de ces leads des fiches (API franchise, fl_meta_attente). Accusé et
 * alerte à l'équipe pour un lead rempli il y a moins de trois jours — la
 * fenêtre du rattrapage horaire — une fois celui-ci démarré
 * (meta_cron_ouvert) ; sinon silencieux, comme l'import de l'historique.
 */
function meta_traiter_attente(): array
{
    return meta_appel_franchise('/meta/attente', ['jours' => meta_cron_ouvert() !== null ? 3 : 0]);
}
function meta_configured(): bool
{
    return trim((string) setting('meta_page_id')) !== '' && trim((string) setting('meta_page_token')) !== ''
        && trim((string) setting('meta_app_secret')) !== '';
}
/* ---- Sonde Meta ---------------------------------------------------------
 * Client, oct. 2026 : « Récupération impossible : (200) API access blocked » —
 * « mettre une sonde pour la raison ». Meta ne dit pas POURQUOI dans ses
 * réponses (ni sous-code ni message « utilisateur » sur ce refus) : la sonde
 * rejoue, en GET seulement (rien n'est écrit, ni chez nous ni chez Meta),
 * chaque maillon de l'accès — la clé de l'application, l'application, le jeton
 * de la Page, la Page, ses formulaires — garde TOUT ce que Meta répond (code,
 * sous-code, messages, en-têtes d'usage x-app-usage…), en tire un verdict et sa
 * cause, note depuis quand l'état dure et prévient l'équipe à chaque
 * changement (bloqué → rétabli). Une heure au plus entre deux passages (cron),
 * à la demande sur l'écran Leads. Jamais un jeton ni la clé dans ce qu'elle
 * garde ou affiche.
 * ---------------------------------------------------------------------- */

/** Un appel GET de la sonde : code HTTP, erreur Meta détaillée, en-têtes d'usage. */
function meta_sonde_appel(string $chemin, array $q): array
{
    if (!function_exists('curl_init')) return ['http' => 0, 'ok' => false, 'reseau' => 'cURL absent'];
    $entetes = [];
    $ch = curl_init(meta_graph_base() . '/' . ltrim($chemin, '/') . '?' . http_build_query($q));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_HEADERFUNCTION => function ($c, $ligne) use (&$entetes) {
            $p = strpos($ligne, ':');
            if ($p !== false) {
                $k = strtolower(trim(substr($ligne, 0, $p)));
                if (in_array($k, ['www-authenticate', 'x-app-usage', 'x-business-use-case-usage', 'x-page-usage'], true)) $entetes[$k] = mb_substr(trim(substr($ligne, $p + 1)), 0, 600);
            }
            return strlen($ligne);
        },
    ]);
    $brut = curl_exec($ch);
    $http = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);
    if ($brut === false) return ['http' => 0, 'ok' => false, 'reseau' => mb_substr($cerr, 0, 200), 'entetes' => $entetes];
    $d = json_decode((string) $brut, true);
    if (!is_array($d)) $d = [];
    $e = is_array($d['error'] ?? null) ? $d['error'] : null;
    $out = ['http' => $http, 'ok' => $http < 400 && $e === null, 'entetes' => $entetes];
    if ($e) {
        foreach (['message', 'type', 'code', 'error_subcode', 'error_user_title', 'error_user_msg', 'fbtrace_id'] as $k) {
            if (isset($e[$k]) && $e[$k] !== '') $out[$k] = is_scalar($e[$k]) ? mb_substr((string) $e[$k], 0, 400) : '';
        }
    }
    // Ce que la réponse apprend sans rien révéler (jamais le jeton rendu par
    // oauth/access_token, jamais le contenu d'un formulaire).
    if (isset($d['data']['is_valid'])) {
        $dt = $d['data'];
        $out['jeton'] = ['valide' => !empty($dt['is_valid']), 'type' => (string) ($dt['type'] ?? ''), 'app' => (string) ($dt['app_id'] ?? ''),
            'expire' => empty($dt['expires_at']) ? null : date('Y-m-d H:i', (int) $dt['expires_at']),
            'permissions' => array_values(array_map('strval', (array) ($dt['scopes'] ?? []))),
            'erreur' => isset($dt['error']['message']) ? mb_substr((string) $dt['error']['message'], 0, 300) : null];
        if (empty($dt['is_valid'])) $out['ok'] = false;
    }
    if (isset($d['name']) && is_string($d['name'])) $out['nom'] = mb_substr($d['name'], 0, 120);
    if (isset($d['data']) && is_array($d['data']) && array_is_list($d['data'])) $out['nombre'] = count($d['data']);
    return $out;
}

/** Les usages (%) annoncés par Meta dans ses en-têtes, le plus haut. */
function meta_sonde_usage(array $etapes): ?int
{
    $max = null;
    foreach ($etapes as $e) {
        foreach (['x-app-usage', 'x-business-use-case-usage', 'x-page-usage'] as $k) {
            if (empty($e['entetes'][$k])) continue;
            if (preg_match_all('/"(?:call_count|total_cputime|total_time)"\s*:\s*(\d+)/', $e['entetes'][$k], $m)) {
                foreach ($m[1] as $v) $max = max((int) $max, (int) $v);
            }
        }
    }
    return $max;
}

/** Un passage de la sonde : verdict, cause, conseil, détail par maillon. */
function meta_sonde(): array
{
    $app = trim((string) setting('meta_app_id'));
    $secret = trim((string) setting('meta_app_secret'));
    $page = trim((string) setting('meta_page_id'));
    $jeton = trim((string) setting('meta_page_token'));
    $at = (new DateTime('now', new DateTimeZone('Europe/Brussels')))->format('Y-m-d H:i:s');
    if ($app === '' || $secret === '' || $page === '' || $jeton === '') {
        return ['at' => $at, 'etat' => 'non_configure', 'raison' => "Connexion Facebook / Instagram incomplète (Paramètres → Intégrations).", 'conseil' => '', 'etapes' => [], 'app' => $app];
    }
    $appJeton = $app . '|' . $secret;
    $etapes = [];
    $etapes[] = ['titre' => "Clé de l'application"] + meta_sonde_appel('oauth/access_token', ['client_id' => $app, 'client_secret' => $secret, 'grant_type' => 'client_credentials']);
    $etapes[] = ["titre" => "L'application"] + meta_sonde_appel($app, ['fields' => 'name', 'access_token' => $appJeton]);
    $etapes[] = ['titre' => 'Jeton de la Page'] + meta_sonde_appel('debug_token', ['input_token' => $jeton, 'access_token' => $appJeton]);
    $etapes[] = ['titre' => 'La Page'] + meta_sonde_appel($page, ['fields' => 'name', 'access_token' => $jeton]);
    $etapes[] = ['titre' => 'Formulaires de la Page'] + meta_sonde_appel($page . '/leadgen_forms', ['fields' => 'id', 'limit' => 1, 'access_token' => $jeton]);

    $ko = array_values(array_filter($etapes, fn ($e) => empty($e['ok'])));
    $msg = fn ($e) => strtolower((string) ($e['message'] ?? ''));
    $codes = array_map(fn ($e) => (int) ($e['code'] ?? 0), $ko);
    $usage = meta_sonde_usage($etapes);
    $lien = 'https://developers.facebook.com/apps/' . rawurlencode($app) . '/dashboard/';
    if (!$ko) $etat = 'ok';
    elseif (count(array_filter($ko, fn ($e) => !empty($e['reseau']))) === count($ko)) $etat = 'reseau';
    elseif (array_filter($ko, fn ($e) => str_contains($msg($e), 'api access blocked'))) $etat = 'bloquee';
    elseif (array_filter($ko, fn ($e) => str_contains($msg($e), 'client secret') || (int) ($e['code'] ?? 0) === 101)) $etat = 'secret';
    elseif (array_intersect($codes, [4, 17, 32, 613, 80001, 80004]) || ($usage !== null && $usage >= 100)) $etat = 'limite';
    elseif (in_array(190, $codes, true) || array_filter($ko, fn ($e) => isset($e['jeton']) && empty($e['jeton']['valide']))) $etat = 'jeton';
    elseif (array_intersect($codes, [10, 200, 283, 3])) $etat = 'permission';
    else $etat = 'erreur';

    // Ce que Meta a dit, mot pour mot, sans doublon.
    $dits = [];
    foreach ($ko as $e) {
        foreach (['error_user_title', 'error_user_msg', 'message'] as $k) if (!empty($e[$k])) $dits[] = $e[$k];
        if (!empty($e['jeton']['erreur'])) $dits[] = $e['jeton']['erreur'];
        if (!empty($e['reseau'])) $dits[] = 'injoignable : ' . $e['reseau'];
    }
    $dits = array_values(array_unique($dits));
    $quels = implode(', ', array_map(fn ($e) => mb_strtolower($e['titre']), $ko));
    $raison = [
        'ok' => 'Tout répond : clé, application, jeton de la Page, Page et formulaires.',
        'bloquee' => "Meta a bloqué l'APPLICATION elle-même : " . count($ko) . ' maillon(s) sur ' . count($etapes) . " refusé(s) ($quels), sa propre clé comprise. Ni le jeton ni les permissions ne sont en cause.",
        'secret' => "La clé secrète de l'application est refusée par Meta.",
        'jeton' => 'Le jeton de la Page est expiré, révoqué ou invalide.',
        'permission' => "Une permission manque, ou l'accès aux prospects n'est pas donné à l'application.",
        'limite' => "Meta limite temporairement les appels de l'application" . ($usage !== null ? " (usage annoncé : $usage %)" : '') . '.',
        'reseau' => 'Meta est injoignable depuis le serveur.',
        'erreur' => "Meta refuse : $quels.",
    ][$etat];
    $conseil = [
        'ok' => '',
        'bloquee' => "Le motif n'est donné que chez Meta : $lien — bandeau rouge en haut du tableau de bord, Alertes (cloche) et e-mail du propriétaire de l'application. Causes fréquentes : contrôle annuel de l'utilisation des données à certifier, vérification de l'entreprise, vérification du compte développeur, restriction pour non-respect des règles (« Demander un examen »). En attendant : téléchargez les prospects chez Meta et déposez le fichier dans « Leads de plus de 90 jours ». Une fois débloqué : Leads → « ↻ Rafraîchir ».",
        'secret' => "Recopiez la clé secrète ($lien → Paramètres → Général → Clé secrète) dans Paramètres → Intégrations → Formulaires Facebook / Instagram, puis « Connecter et tester ».",
        'jeton' => "Collez un nouveau jeton (utilisateur système du Business Manager, qui n'expire pas) dans Paramètres → Intégrations, puis « Connecter et tester ».",
        'permission' => "Business Suite → Paramètres de l'entreprise → Intégrations → Accès aux prospects : autorisez l'application ; le jeton doit porter leads_retrieval et pages_manage_metadata.",
        'limite' => 'Rien à faire : la limite se lève seule, la sonde le dira.',
        'reseau' => "Réessayez plus tard ; si cela dure, l'hébergeur bloque peut-être graph.facebook.com.",
        'erreur' => "Le détail ci-dessous dit ce que Meta répond à chaque maillon.",
    ][$etat];
    return ['at' => $at, 'etat' => $etat, 'raison' => $raison, 'meta' => $dits, 'conseil' => $conseil, 'usage' => $usage,
        'app' => $app, 'lien' => $lien, 'etapes' => array_map(fn ($e) => array_diff_key($e, ['entetes' => 1]) + (empty($e['entetes']) ? [] : ['entetes' => $e['entetes']]), $etapes)];
}

/**
 * Passe la sonde, garde le résultat (`meta_sonde`) et l'historique des
 * changements d'état (`meta_sonde_hist`, 30 derniers), et prévient l'équipe
 * (« Prévenir à chaque nouveau lead ») quand l'état CHANGE — pas à chaque
 * passage : un blocage qui dure trois jours n'envoie qu'un e-mail.
 */
function meta_sonde_passer(): array
{
    $avant = json_decode((string) setting('meta_sonde'), true);
    $r = meta_sonde();
    $change = !is_array($avant) || ($avant['etat'] ?? '') !== $r['etat'];
    $r['depuis'] = !$change && !empty($avant['depuis']) ? (string) $avant['depuis'] : $r['at'];
    setting_put('meta_sonde', json_encode($r, JSON_UNESCAPED_UNICODE));
    if ($change) {
        $hist = json_decode((string) setting('meta_sonde_hist'), true);
        $hist = is_array($hist) ? $hist : [];
        array_unshift($hist, ['at' => $r['at'], 'etat' => $r['etat'], 'raison' => $r['raison'], 'meta' => array_slice($r['meta'] ?? [], 0, 3)]);
        setting_put('meta_sonde_hist', json_encode(array_slice($hist, 0, 30), JSON_UNESCAPED_UNICODE));
        // Premier passage sans souci : rien à annoncer.
        $annoncer = $r['etat'] !== 'non_configure' && (is_array($avant) || $r['etat'] !== 'ok');
        if ($annoncer && smtp_configured()) {
            $titre = $r['etat'] === 'ok' ? 'Accès Meta rétabli' : 'Accès Meta : ' . ['bloquee' => 'application bloquée', 'secret' => 'clé refusée', 'jeton' => 'jeton expiré', 'permission' => 'permission manquante', 'limite' => 'limite atteinte', 'reseau' => 'injoignable', 'erreur' => 'erreur'][$r['etat']];
            $url = (string) setting('crm_public_url');
            $corps = "$titre — constaté le {$r['at']}.\n\n{$r['raison']}\n"
                . (!empty($r['meta']) ? "\nCe que Meta répond : « " . implode(' » · « ', $r['meta']) . " »\n" : '')
                . ($r['conseil'] !== '' ? "\nQue faire : {$r['conseil']}\n" : '')
                . ($r['etat'] === 'ok' ? "\nLes leads arrivés pendant l'interruption : CRM → Leads → « Récupérer tous mes leads chez Meta » → « ↻ Rafraîchir ».\n" : '')
                . ($url !== '' ? "\nCRM : " . rtrim($url, '/') . "/\n" : '')
                . "\n— la sonde Meta du CRM (un e-mail à chaque changement d'état, pas plus).";
            foreach (array_filter(array_map('trim', explode(',', (string) (setting('lead_mail_to') ?: 'franchise@atelierby.be'))), fn ($a) => filter_var($a, FILTER_VALIDATE_EMAIL)) as $dest) {
                $err = null;
                if (!smtp_send($dest, "[CRM] $titre", $corps, $err, [], mail_html_for($corps))) error_log("meta sonde e-mail $dest : $err");
            }
        }
        audit_log('meta_sonde', 'settings', $r['etat'], ['raison' => $r['raison']]);
    }
    return $r + ['historique' => json_decode((string) setting('meta_sonde_hist'), true) ?: []];
}

/**
 * Rattrapage : demande à l'API franchise de relire les leads des derniers jours.
 * Uniquement vers l'adresse ENREGISTRÉE (saisie, ou figée par « Connecter et
 * tester ») : la requête porte le jeton du cron, elle ne part jamais vers une
 * adresse déduite d'un en-tête Host.
 */
function meta_rattrapage(int $jours, bool $silencieux = false): array
{
    // Silencieux = import d'historique : fiches créées sans accusé ni
    // alerte à l'équipe (décision client). Le rattrapage horaire, lui,
    // reprend des webhooks perdus : il prévient comme un lead en direct.
    $d = meta_appel_franchise('/meta/sync', ['jours' => $jours, 'silencieux' => $silencieux]);
    // Leads vus mais pas examinés : au-delà de 150 fiches par passage, l'API
    // franchise les compte dans `vus` sans les traiter. Sans ce compte, un
    // import de 90 jours coupé à mi-chemin passait pour complet — et le cron
    // ne remonte que trois jours.
    if ($d['ok'] && isset($d['vus'])) {
        $d['restants'] = max(0, (int) $d['vus'] - array_sum(array_map(fn ($k) => (int) ($d[$k] ?? 0), ['crees', 'existants', 'deja', 'sansEmail', 'enAttente', 'erreurs'])));
    }
    return $d;
}

/**
 * Appel à l'API de la page franchise (rattrapage, relecture des leads).
 * Uniquement vers l'adresse ENREGISTRÉE : la requête porte le jeton du cron.
 */
function meta_appel_franchise(string $route, array $corps): array
{
    $cb = meta_callback_stored();
    if ($cb === '') return ['ok' => false, 'error' => "Cliquez d'abord « Connecter et tester » : l'adresse de l'API de la page franchise y est vérifiée puis retenue."];
    if (!function_exists('curl_init')) return ['ok' => false, 'error' => 'Extension cURL absente du serveur.'];
    $url = preg_replace('#/meta/leads$#', '', $cb) . $route;
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 250, CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Sync-Token: ' . push_cron_token()],
        CURLOPT_POSTFIELDS => json_encode($corps),
    ]);
    $raw = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    $d = is_string($raw) ? json_decode($raw, true) : null;
    if (!is_array($d)) return ['ok' => false, 'error' => "L'API de la page franchise ne répond pas ($url, HTTP $code)."];
    // Un refus de l'API franchise (jeton du cron refusé → 403, route absente
    // d'une version ancienne → 404) répond `{error}` sans `ok` : l'écran le
    // prenait pour une « réponse inattendue » et le bilan horaire pour un
    // échec sans raison. On le dit en clair.
    if (!isset($d['ok']) || !is_bool($d['ok'])) {
        $raison = trim((string) ($d['error'] ?? ''));
        return ['ok' => false, 'error' => $raison === 'forbidden'
            ? "L'API de la page franchise refuse le jeton du cron ($url, HTTP $code) — les deux API doivent lire la même base."
            : ($code === 404 ? "L'API de la page franchise n'a pas encore cette fonction ($url) — attendez la fin du déploiement."
            : "Réponse inattendue de l'API de la page franchise ($url, HTTP $code" . ($raison !== '' ? ", $raison" : '') . ').')];
    }
    return $d;
}

/**
 * « 🔍 Pourquoi des e-mails manquent ? » (écran Leads) : interroge Meta avec les
 * vrais réglages et dit, en clair, d'où vient chaque lead sans adresse :
 *  · le jeton (valide ? permission leads_retrieval ?) ;
 *  · les formulaires (posent-ils une question e-mail ? — Meta rend `questions`) ;
 *  · les derniers leads « sans e-mail » et en erreur, relus un par un : les
 *    champs que Meta renvoie réellement, et la raison.
 * Lecture seule : rien n'est modifié.
 */
function meta_cause_erreur(string $m): string
{
    // L'APPLICATION elle-même est bloquée par Meta (restriction, vérification
    // demandée, examen d'utilisation des données en retard…) : aucun jeton ne
    // marchera tant que ce n'est pas levé.
    if (preg_match('/api access blocked/i', $m)) {
        return "Meta a BLOQUÉ l'accès API de votre application : ouvrez developers.facebook.com → Mes apps → votre application ; un bandeau en haut du tableau de bord dit pourquoi (vérification de l'entreprise, contrôle d'utilisation des données, restriction) et quoi faire. Tant qu'il est là, aucun jeton ne fonctionne.";
    }
    if (preg_match('/lead.?access|leads.?access|crm access|acc[eè]s aux prospects/i', $m)) {
        return "Meta bloque l'accès aux prospects pour l'application du CRM : dans Business Suite → Paramètres de l'entreprise → Intégrations → Accès aux prospects, ouvrez la Page et donnez l'accès à votre application. (Quand un outil comme monday.com y est seul autorisé, toutes les autres applications sont bloquées.)";
    }
    if (preg_match('/\(190\)/', $m)) return "Le jeton de la Page a expiré ou a été révoqué (mot de passe Facebook changé, déconnexion, ou jeton de l'Explorateur de l'API Graph non prolongé). Générez-en un nouveau POUR VOTRE APPLICATION, collez-le dans Paramètres → Intégrations → Formulaires Facebook / Instagram → Jeton, puis « Connecter et tester » : le CRM le prolonge et garde un jeton de Page sans expiration.";
    if (preg_match('/\((10|200|283|3)\)/', $m)) return "Permission refusée : le jeton doit porter leads_retrieval et l'application doit avoir l'accès aux prospects de la Page (Business Suite → Paramètres de l'entreprise → Intégrations → Accès aux prospects).";
    if (preg_match('/\(100\)/', $m)) return "Meta ne rend plus ce lead (supprimé, lead de test, ou plus de 90 jours).";
    if (preg_match('/\((4|17|32|613)\)/', $m)) return "Limite d'appels Meta atteinte : réessayez dans une heure.";
    return $m;
}

function meta_diagnostic(): array
{
    $page = (string) preg_replace('/[^0-9]/', '', (string) setting('meta_page_id'));
    $jeton = trim((string) setting('meta_page_token'));
    $appId = trim((string) setting('meta_app_id'));
    $secret = trim((string) setting('meta_app_secret'));
    $constats = [];
    $dire = function (string $niveau, string $titre, string $detail) use (&$constats): void { $constats[] = ['niveau' => $niveau, 'titre' => $titre, 'detail' => $detail]; };
    if ($page === '' || $jeton === '') {
        $dire('erreur', 'Connexion Meta', "Pas de Page ou pas de jeton : Paramètres → Intégrations → Formulaires Facebook / Instagram.");
        return ['ok' => true, 'constats' => $constats, 'leads' => [], 'formulaires' => []];
    }

    // 1. Le jeton.
    if ($appId !== '' && $secret !== '') {
        $dbg = meta_graph('GET', 'debug_token', ['input_token' => $jeton], "$appId|$secret");
        if (!$dbg['ok']) $dire(preg_match('/api access blocked/i', (string) $dbg['error']) ? 'erreur' : 'alerte', 'Application Meta', meta_cause_erreur((string) $dbg['error']));
        else {
            $info = (array) ($dbg['data']['data'] ?? []);
            $scopes = array_map('strval', (array) ($info['scopes'] ?? []));
            if (empty($info['is_valid'])) $dire('erreur', 'Jeton', "Jeton invalide ou expiré : générez-en un nouveau, puis « Connecter et tester ».");
            elseif (!in_array('leads_retrieval', $scopes, true)) $dire('erreur', 'Jeton', "Le jeton n'a pas la permission leads_retrieval : Meta ne rend aucune réponse de formulaire. Régénérez-le en cochant leads_retrieval.");
            else {
                $exp = (int) ($info['expires_at'] ?? 0);
                $dire('ok', 'Jeton', 'Valide, permission leads_retrieval présente' . ($exp > 0 ? ', expire le ' . date('d/m/Y', $exp) : ', sans expiration') . '.');
            }
        }
    }

    // 2. Les formulaires : demandent-ils l'e-mail ?
    $forms = [];
    $avecQuestions = true;
    $r = meta_graph('GET', "$page/leadgen_forms", ['fields' => 'id,name,status,questions{key,label,type}', 'limit' => 100], $jeton);
    if (!$r['ok']) { $avecQuestions = false; $r = meta_graph('GET', "$page/leadgen_forms", ['fields' => 'id,name,status', 'limit' => 100], $jeton); }
    for ($n = 0; $r['ok'] && $n < 5; $n++) {
        foreach ((array) ($r['data']['data'] ?? []) as $f) if (!empty($f['id'])) $forms[(string) $f['id']] = $f;
        $next = (string) ($r['data']['paging']['next'] ?? '');
        if ($next === '') break;
        $r = meta_graph('GET', $next);
    }
    if (!$r['ok'] && !$forms) $dire('erreur', 'Formulaires', meta_cause_erreur((string) $r['error']));
    $demandeEmail = function (array $f): ?bool {
        if (!array_key_exists('questions', $f)) return null;
        foreach ((array) ($f['questions']['data'] ?? $f['questions'] ?? []) as $q) {
            if (!is_array($q)) continue;
            if (strtoupper((string) ($q['type'] ?? '')) === 'EMAIL' || preg_match('/mail|courriel/i', (string) ($q['key'] ?? '') . ' ' . (string) ($q['label'] ?? ''))) return true;
        }
        return false;
    };
    $listeForms = [];
    $sansQuestionEmail = [];
    $inconnus = 0;
    foreach ($forms as $id => $f) {
        $d = $demandeEmail($f);
        $listeForms[] = ['id' => $id, 'nom' => (string) ($f['name'] ?? ''), 'statut' => (string) ($f['status'] ?? ''), 'email' => $d];
        if ($d === false) $sansQuestionEmail[] = '« ' . ((string) ($f['name'] ?? $id)) . ' »';
        if ($d === null) $inconnus++;
    }
    if ($forms) {
        if (!$avecQuestions || $inconnus === count($forms)) $dire('alerte', 'Formulaires', count($forms) . " formulaire(s) lus, mais Meta ne dit pas leurs questions à ce jeton : impossible de vérifier qu'ils demandent l'e-mail.");
        elseif ($sansQuestionEmail) $dire('erreur', 'Formulaires sans question e-mail', implode(', ', $sansQuestionEmail) . " ne demande(nt) PAS d'adresse e-mail : Meta n'en a donc aucune pour leurs leads, aucune application ne peut la récupérer. Ajoutez la question « E-mail » (préremplie par Facebook) à ces formulaires — dans Meta, un formulaire publié ne se modifie pas : dupliquez-le, ajoutez la question, et mettez la copie dans la publicité.");
        elseif ($inconnus === 0) $dire('ok', 'Formulaires', count($forms) . ' formulaire(s) : tous demandent une adresse e-mail.');
        else $dire('ok', 'Formulaires', (count($forms) - $inconnus) . ' formulaire(s) demandent une adresse e-mail ; ' . $inconnus . " dont Meta ne dit pas les questions.");
    }

    // 3. Les leads sans e-mail et en erreur, relus un par un.
    $lignes = [];
    try {
        $lignes = db()->query("(SELECT leadgen_id, status, name, form_id, form_name, error FROM fl_meta_leads WHERE status = 'sans_email' ORDER BY COALESCE(created_time, received_at) DESC LIMIT 8)
            UNION ALL (SELECT leadgen_id, status, name, form_id, form_name, error FROM fl_meta_leads WHERE status = 'erreur' ORDER BY received_at DESC LIMIT 4)")->fetchAll();
    } catch (Throwable $e) { /* journal absent */ }
    $leads = [];
    $causes = [];
    foreach ($lignes as $l) {
        $id = (string) $l['leadgen_id'];
        $form = (string) ($l['form_id'] ?? '');
        $nomForm = (string) ($l['form_name'] ?? '') ?: (string) ($forms[$form]['name'] ?? $form);
        $g = meta_graph('GET', $id, ['fields' => 'field_data,form_id,created_time'], $jeton);
        if (!$g['ok']) {
            $cause = meta_cause_erreur((string) $g['error']);
            $leads[] = ['id' => $id, 'nom' => (string) ($l['name'] ?? ''), 'formulaire' => $nomForm, 'champs' => [], 'cause' => $cause, 'niveau' => 'erreur'];
            $causes[$cause] = ($causes[$cause] ?? 0) + 1;
            continue;
        }
        [$flat] = meta_lead_fields((array) ($g['data']['field_data'] ?? []));
        $co = meta_lead_coord($flat);
        $champs = array_keys($flat);
        $d = isset($forms[$form]) ? $demandeEmail($forms[$form]) : null;
        if ($co['email'] !== '') {
            $cause = "Adresse lisible maintenant ({$co['email']}) : cliquez « ↻ Récupérer e-mails et réponses », la fiche sera créée.";
            $niveau = 'ok';
        } elseif ($co['emailBrut'] !== '') {
            $cause = "La personne a tapé « {$co['emailBrut']} », qui n'est pas une adresse valide : corrigez-la avec « Créer le candidat » (ou appelez-la).";
            $niveau = 'alerte';
        } elseif ($d === false) {
            $cause = "Le formulaire « $nomForm » ne demande pas l'e-mail : Meta n'en a pas. À rappeler au téléphone.";
            $niveau = 'erreur';
        } elseif ($d === true) {
            $cause = "Le formulaire demande l'e-mail, mais Meta rend ce lead SANS lui (question ajoutée après ce lead, ou laissée vide). Champs rendus : " . (implode(', ', $champs) ?: 'aucun') . '.';
            $niveau = 'erreur';
        } else {
            $cause = "Meta ne rend aucune adresse pour ce lead. Champs rendus : " . (implode(', ', $champs) ?: 'aucun') . '.';
            $niveau = 'erreur';
        }
        $leads[] = ['id' => $id, 'nom' => (string) ($l['name'] ?? ''), 'formulaire' => $nomForm, 'champs' => $champs, 'cause' => $cause, 'niveau' => $niveau];
    }
    foreach ($causes as $cause => $n) $dire('erreur', "$n lead(s) illisible(s) chez Meta", $cause);
    if (!$lignes) $dire('ok', 'Journal', "Aucun lead « sans e-mail » ni en erreur dans le journal.");
    return ['ok' => true, 'constats' => $constats, 'leads' => $leads, 'formulaires' => $listeForms];
}

/**
 * Le rattrapage horaire repêche des webhooks PERDUS : il prévient comme un
 * lead en direct (accusé, alerte à l'équipe). Il ne démarre donc qu'une fois
 * l'historique réglé. Sans cette attente, le premier passage après
 * « Connecter et tester » prenait les leads des trois derniers jours —
 * arrivés avant la connexion, formulaires pas encore réglés — pour des leads
 * en direct : accusé dans la langue déclarée chez Meta (en_US → anglais),
 * sans l'emplacement du formulaire, une alerte par fiche, avant même l'import
 * silencieux.
 * Il s'ouvre (une fois pour toutes) par un import complet d'au moins trois
 * jours (bouton « Récupérer »), ou trois jours après la première connexion
 * réussie : sa fenêtre ne contient plus alors que des leads arrivés depuis.
 * Une installation où un rattrapage avait déjà abouti avant cette règle
 * reste ouverte — décidé une seule fois, avant tout import de cette version.
 * Renvoie la date d'ouverture, ou null tant qu'il attend.
 */
function meta_cron_ouvert(): ?string
{
    $o = trim((string) setting('meta_cron_ouvert'));
    if ($o !== '') return $o;
    $ouvrir = false;
    try {
        if (setting('meta_cron_migre') === null) {
            setting_put('meta_cron_migre', '1');
            if (trim((string) setting('meta_sync_last')) !== '') $ouvrir = true;
        }
        $c = strtotime((string) setting('meta_connecte_le')) ?: 0;
        if ($c > 0 && time() - $c >= 3 * 86400) $ouvrir = true;
        if (!$ouvrir) return null;
        $o = date('Y-m-d H:i:s');
        setting_put('meta_cron_ouvert', $o);
        return $o;
    } catch (Throwable $e) { return null; }
}

/**
 * Réglage par formulaire de prospects (`meta_forms`) : la langue et
 * l'emplacement de chaque formulaire, lus par l'API franchise
 * (fl_meta_traiter). Les formulaires du client portent le nom d'une ville
 * (« FRANCHISE TUBIZE-V2 ») et plusieurs sont déclarés en_US chez Meta alors
 * qu'ils sont en français : sans ce réglage, des candidats francophones
 * recevaient leurs e-mails en anglais.
 * {"<id>": {"lang": "fr"|"nl"|"en"|"", "oppId": int|null}} — '' = la langue
 * déclarée chez Meta ; formulaire absent = langue de Meta, sans emplacement.
 * Une entrée {"lang": "", "oppId": null} dit la même chose à l'API franchise,
 * mais l'équipe l'a choisie : son nom ne repropose plus d'emplacement.
 *
 * @return array<string, array{lang: string, oppId: int|null}>
 */
function meta_forms_cfg(): array
{
    $d = json_decode((string) setting('meta_forms'), true);
    $out = [];
    foreach (is_array($d) ? $d : [] as $id => $f) {
        $id = (string) $id;
        if (!preg_match('/^\d{1,40}$/', $id) || !is_array($f)) continue;
        $out[$id] = [
            'lang' => in_array($f['lang'] ?? '', ['fr', 'nl', 'en'], true) ? (string) $f['lang'] : '',
            'oppId' => is_numeric($f['oppId'] ?? null) && (int) $f['oppId'] > 0 ? (int) $f['oppId'] : null,
        ];
    }
    return $out;
}

/**
 * Emplacements qu'un formulaire peut viser : les non archivés (un
 * emplacement attribué l'est aussi — l'API franchise le refuserait). Même
 * libellé que la page franchise (fl_opp_nom) : « Ville — lieu ».
 *
 * @return list<array{id: int, label: string, city: string, status: string, kind: string, onLanding: bool}>
 */
function meta_forms_emplacements(): array
{
    opp_ensure_market_columns();
    $out = [];
    foreach (db()->query('SELECT * FROM cd_opportunities WHERE archived = 0 ORDER BY position, id')->fetchAll() as $o) {
        $out[] = [
            'id' => (int) $o['id'],
            'label' => trim(trim((string) ($o['city'] ?? '')) . ' — ' . trim((string) ($o['spot'] ?? '')), ' —'),
            'city' => trim((string) ($o['city'] ?? '')),
            'status' => (string) ($o['status'] ?? ''), 'kind' => (string) ($o['kind'] ?? ''),
            'onLanding' => (bool) ($o['on_landing'] ?? 0),
        ];
    }
    return $out;
}

/** Texte comparable : minuscules, sans accents, tout ce qui n'est ni lettre ni chiffre devient une espace. */
function meta_forms_norm(string $s): string
{
    $s = mb_strtolower($s);
    if (class_exists('Normalizer')) $s = (string) Normalizer::normalize($s, Normalizer::FORM_D);
    // Sans l'extension intl : les accents des villes belges, à la main.
    else $s = strtr($s, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i',
        'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ÿ' => 'y', 'ñ' => 'n']);
    $s = (string) preg_replace('/\p{Mn}+/u', '', $s);
    return trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $s));
}

/**
 * L'emplacement que le NOM d'un formulaire désigne (« FRANCHISE TUBIZE-V2 »
 * → Tubize) : la ville en mot entier — « Ath » ne désigne pas « Athus ».
 * Une simple proposition, rien n'est écrit tant que l'équipe n'a pas
 * enregistré. On ne propose que les certaines : deux emplacements dans la
 * ville (et un nom qui ne précise pas lequel), ou deux villes citées → null.
 *
 * @param list<array{id: int, label: string, city: string}> $emplacements
 */
function meta_forms_suggestion(string $nomFormulaire, array $emplacements): ?array
{
    $nom = ' ' . meta_forms_norm($nomFormulaire) . ' ';
    if (trim($nom) === '') return null;
    $dans = fn (string $x): bool => $x !== '' && str_contains($nom, " $x ");
    $trouves = [];
    foreach ($emplacements as $e) {
        $ville = meta_forms_norm($e['city']);
        if (mb_strlen($ville) >= 3 && $dans($ville)) $trouves[] = $e + ['_v' => $ville];
    }
    // « Braine » et « Braine le Comte » trouvés tous deux : la plus longue
    // l'emporte, la courte n'est qu'un morceau de l'autre.
    $trouves = array_values(array_filter($trouves, function ($e) use ($trouves): bool {
        foreach ($trouves as $autre) {
            if ($autre['_v'] !== $e['_v'] && str_contains(" {$autre['_v']} ", " {$e['_v']} ")) return false;
        }
        return true;
    }));
    // Plusieurs emplacements trouvés. Deux villes citées (« MONS / LA
    // LOUVIERE ») : rien. Dans UNE ville, seul un lieu écrit dans le nom
    // (« Namur Gare ») départage — un emplacement sans lieu n'a que la ville
    // pour libellé, il passerait toujours : « HANNUT » face à « Hannut » et
    // « Hannut — Gare » ne dit pas lequel.
    if (count($trouves) > 1) {
        if (count(array_unique(array_column($trouves, '_v'))) > 1) return null;
        $trouves = array_values(array_filter($trouves, function ($e) use ($dans): bool {
            $libelle = meta_forms_norm($e['label']);
            return mb_strlen($libelle) > mb_strlen($e['_v']) && $dans($libelle);
        }));
    }
    return count($trouves) === 1 ? ['oppId' => $trouves[0]['id'], 'label' => $trouves[0]['label']] : null;
}

/**
 * Les formulaires de la Page, lus chez Meta, avec leur réglage enregistré et
 * l'emplacement que leur nom suggère — et la liste des emplacements
 * proposables, pour que l'écran n'ait qu'un appel à faire.
 */
function meta_forms_liste(): array
{
    $page = preg_replace('/[^0-9]/', '', (string) setting('meta_page_id'));
    $jeton = trim((string) setting('meta_page_token'));
    if ($page === '' || $jeton === '') {
        return ['ok' => false, 'error' => "Renseignez l'ID de la Page et le jeton, enregistrez, puis « Connecter et tester »."];
    }
    $liste = [];
    $r = meta_graph('GET', "$page/leadgen_forms", ['fields' => 'id,name,status,locale', 'limit' => 100], $jeton);
    // Même pagination que le rattrapage (API franchise) : cinq pages au plus.
    for ($n = 0; $r['ok'] && $n < 5; $n++) {
        foreach ((array) ($r['data']['data'] ?? []) as $f) if (is_array($f) && !empty($f['id'])) $liste[] = $f;
        $next = (string) ($r['data']['paging']['next'] ?? '');
        if ($next === '') break;
        $r = meta_graph('GET', $next);
    }
    $cfg = meta_forms_cfg();
    $attente = meta_en_attente();
    $avertissement = null;
    if (!$r['ok']) {
        // Meta ne répond pas (application bloquée, jeton expiré…) : les
        // formulaires connus par les leads reçus, et ceux déjà réglés, restent
        // validables — sinon un lead en attente ne deviendrait jamais une fiche.
        $connus = [];
        try {
            if (db()->query("SHOW TABLES LIKE 'fl_meta_leads'")->fetch()) {
                foreach (db()->query("SELECT form_id, MAX(form_name) AS nom FROM fl_meta_leads WHERE form_id IS NOT NULL AND form_id <> '' GROUP BY form_id")->fetchAll() as $x) {
                    $connus[(string) $x['form_id']] = (string) ($x['nom'] ?? '');
                }
            }
        } catch (Throwable $e) { /* journal illisible */ }
        foreach (array_keys($cfg) as $id) if (!isset($connus[(string) $id])) $connus[(string) $id] = '';
        if (!$connus) return ['ok' => false, 'error' => (string) $r['error']];
        $liste = [];
        foreach ($connus as $id => $nom) $liste[] = ['id' => (string) $id, 'name' => $nom, 'status' => '', 'locale' => ''];
        $avertissement = 'Meta ne répond pas : formulaires tirés des leads déjà reçus (sans leur langue déclarée chez Meta) — ' . mb_substr((string) $r['error'], 0, 200);
    } else {
        // Formulaire qui a des leads en attente mais que Meta ne liste plus
        // (supprimé ; leads venus d'un fichier) : il reste validable.
        $vus = array_flip(array_map(fn ($f) => (string) preg_replace('/[^0-9]/', '', (string) $f['id']), $liste));
        foreach ($attente as $id => $a) if (!isset($vus[(string) $id])) $liste[] = ['id' => (string) $id, 'name' => $a['nom'], 'status' => 'DELETED', 'locale' => ''];
    }

    $emplacements = meta_forms_emplacements();
    $actifs = array_column($emplacements, 'label', 'id');
    $forms = [];
    foreach ($liste as $f) {
        $id = preg_replace('/[^0-9]/', '', (string) $f['id']);
        if ($id === '') continue;
        $locale = trim((string) ($f['locale'] ?? ''));
        $reg = $cfg[$id] ?? null;
        $opp = $reg['oppId'] ?? null;
        // Emplacement enregistré puis archivé ou attribué : l'API franchise
        // l'ignore désormais. On le dit au lieu de l'effacer en silence.
        $perdu = null;
        if ($opp !== null && !isset($actifs[$opp])) {
            $st = db()->prepare('SELECT city, spot FROM cd_opportunities WHERE id = ?');
            $st->execute([$opp]);
            $o = $st->fetch();
            $perdu = $o ? trim(trim((string) $o['city']) . ' — ' . trim((string) ($o['spot'] ?? '')), ' —') : "n° $opp (supprimé)";
            $opp = null;
        }
        $forms[] = [
            'id' => $id,
            'name' => trim((string) ($f['name'] ?? '')),
            'status' => strtoupper(trim((string) ($f['status'] ?? ''))),
            'locale' => $locale,
            'metaLang' => meta_lang($locale),
            'lang' => $reg['lang'] ?? '',
            'oppId' => $opp,
            // Un réglage existe pour ce formulaire (sinon : suggestion à confirmer).
            'saved' => $reg !== null,
            'oppPerdu' => $perdu,
            'suggestion' => meta_forms_suggestion((string) ($f['name'] ?? ''), $emplacements),
            // Leads arrivés pendant qu'il n'était pas validé : sans fiche.
            'attente' => $attente[$id]['n'] ?? 0,
        ];
    }
    return ['ok' => true, 'forms' => $forms, 'emplacements' => $emplacements, 'avertissement' => $avertissement];
}

/** Jeton du endpoint cron de relève (généré une fois). */
function push_cron_token(): string
{
    $t = setting('cron_token');
    if (!$t) { $t = bin2hex(random_bytes(16)); setting_put('cron_token', $t); }
    return (string) $t;
}

/** Resolve the Anthropic API key: DB setting, then env, then config.local. */
function ai_key(): ?string
{
    global $config;
    return setting('anthropic_api_key')
        ?: (getenv('ANTHROPIC_API_KEY') ?: null)
        ?: ($config['anthropic_api_key'] ?? null);
}

function ai_model(): string
{
    global $config;
    return setting('ai_model') ?: ($config['ai_model'] ?? 'claude-opus-5');
}

/** Prompt par défaut du bouton « Corriger » des annotations (Paramètres → IA). */
const NOTE_POLISH_DEFAULT = "Corrige l'orthographe, la grammaire et la ponctuation de cette annotation de CRM (rédigée en français) et mets-la légèrement en forme : phrases complètes et claires, tirets pour les énumérations si utile. Conserve STRICTEMENT le sens, le ton, les noms propres, chiffres, dates et abréviations métier — n'ajoute, ne retire et n'invente aucune information. Réponds UNIQUEMENT avec le texte corrigé, sans commentaire ni guillemets.";

/** Prompt effectif : celui saisi dans les Paramètres, sinon le défaut. */
function note_polish_prompt(): string
{
    $p = trim((string) (setting('note_polish_prompt') ?? ''));
    return $p !== '' ? $p : NOTE_POLISH_DEFAULT;
}

/** Store an uploaded document file + metadata in the Lexique; returns its id. */
function doc_upload(array $b, ?string $user): int
{
    if (empty($_FILES['file']) || ($_FILES['file']['error'] ?? 1) !== UPLOAD_ERR_OK) {
        out(['error' => 'no_file'], 422);
    }
    $f = $_FILES['file'];
    $ext = strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION));
    $allowed = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'gif' => 'image/gif', 'txt' => 'text/plain'];
    if (!isset($allowed[$ext])) out(['error' => 'bad_type'], 422);
    if ((int) $f['size'] > 25 * 1024 * 1024) out(['error' => 'too_large'], 422);
    $dir = __DIR__ . '/../uploads/documents';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) out(['error' => 'mkdir_failed'], 500);
    $name = bin2hex(random_bytes(6)) . '.' . $ext;
    if (!move_uploaded_file($f['tmp_name'], "$dir/$name")) out(['error' => 'save_failed'], 500);
    $web = '/crm/uploads/documents/' . $name;
    $typeId = isset($b['typeId']) && $b['typeId'] !== '' && $b['typeId'] !== null ? (int) $b['typeId'] : null;
    $label = mb_substr(trim((string) ($b['name'] ?? ($f['name'] ?? 'Document'))), 0, 200) ?: 'Document';
    db()->prepare('INSERT INTO crm_documents (type_id, name, prospect, stage_label, status, body, file_path, mime, source_kind, created_by) VALUES (?,?,?,?,?,?,?,?,\'televerse\',?)')
        ->execute([
            $typeId, $label,
            isset($b['prospect']) && $b['prospect'] !== '' ? mb_substr((string) $b['prospect'], 0, 200) : null,
            isset($b['stageLabel']) && $b['stageLabel'] !== '' ? mb_substr((string) $b['stageLabel'], 0, 160) : null,
            'genere', '', $web, $allowed[$ext], $user !== null ? mb_substr($user, 0, 160) : null,
        ]);
    return (int) db()->lastInsertId();
}

/** Call the Anthropic Messages API to read + structure a document. */
function ai_analyze(int $id): array
{
    $key = ai_key();
    if (!$key) out(['error' => 'ai_not_configured'], 400);
    $doc = document_get($id);
    if (!$doc) out(['error' => 'not_found'], 404);

    // Build the document/image/text content block from the stored file or HTML body.
    $block = null;
    if (!empty($doc['fileUrl'])) {
        $path = __DIR__ . '/../uploads/documents/' . basename((string) $doc['fileUrl']);
        if (!is_file($path)) out(['error' => 'file_missing'], 404);
        $mime = (string) ($doc['mime'] ?? 'application/pdf');
        $data = base64_encode((string) file_get_contents($path));
        if ($mime === 'application/pdf') {
            $block = ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => $data]];
        } elseif (strpos($mime, 'image/') === 0) {
            $block = ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => $data]];
        } else {
            $block = ['type' => 'text', 'text' => "Document:\n" . mb_substr((string) file_get_contents($path), 0, 120000)];
        }
    } else {
        $txt = trim(preg_replace('/\s+/', ' ', strip_tags((string) ($doc['body'] ?? ''))) ?? '');
        if ($txt === '') out(['error' => 'nothing_to_analyze'], 422);
        $block = ['type' => 'text', 'text' => "Document:\n" . mb_substr($txt, 0, 120000)];
    }

    $prompt = "Tu es un assistant juridique pour une enseigne de franchise. Lis le document ci-dessus et réponds UNIQUEMENT par un objet JSON valide, sans aucun texte autour, de la forme :\n"
        . '{"resume":"synthèse claire en français, 3 à 6 phrases","champs":[{"libelle":"…","valeur":"…"}],"alertes":["…"]}' . "\n"
        . "Extrais les informations clés (parties, dates, montants, loyer, durée et échéance de bail, conditions particulières). "
        . "Dans \"alertes\", signale les échéances proches ou points de vigilance. N'invente aucune information absente du document.";

    $payload = json_encode([
        'model'      => ai_model(),
        'max_tokens' => 8000,
        'messages'   => [[
            'role'    => 'user',
            'content' => [$block, ['type' => 'text', 'text' => $prompt]],
        ]],
    ], JSON_UNESCAPED_UNICODE);

    $ch = curl_init('https://api.anthropic.com/v1/messages');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => ['x-api-key: ' . $key, 'anthropic-version: 2023-06-01', 'content-type: application/json'],
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_TIMEOUT        => 180,
    ]);
    $resp = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $cerr = curl_error($ch);
    curl_close($ch);

    if ($resp === false) out(['error' => 'ai_request_failed', 'detail' => $cerr], 502);
    $data = json_decode((string) $resp, true);
    if ($code >= 400) out(['error' => 'ai_error', 'status' => $code, 'detail' => $data['error']['message'] ?? mb_substr((string) $resp, 0, 300)], 502);
    if (($data['stop_reason'] ?? '') === 'refusal') out(['error' => 'ai_refusal'], 200);

    $text = '';
    foreach (($data['content'] ?? []) as $blk) {
        if (($blk['type'] ?? '') === 'text') $text .= $blk['text'];
    }
    // Tolerant JSON extraction: take the outermost {...}.
    $parsed = null;
    $s = strpos($text, '{');
    $e = strrpos($text, '}');
    if ($s !== false && $e !== false && $e > $s) {
        $parsed = json_decode(substr($text, $s, $e - $s + 1), true);
    }
    $summary = is_array($parsed) && isset($parsed['resume']) ? (string) $parsed['resume'] : trim($text);
    $fields  = is_array($parsed) && isset($parsed['champs']) && is_array($parsed['champs']) ? array_values($parsed['champs']) : [];
    $alerts  = is_array($parsed) && isset($parsed['alertes']) && is_array($parsed['alertes']) ? array_values($parsed['alertes']) : [];
    $model   = (string) ($data['model'] ?? ai_model());

    db()->prepare('UPDATE crm_documents SET ai_summary = ?, ai_fields = ?, ai_alerts = ?, ai_model = ?, ai_at = NOW() WHERE id = ?')
        ->execute([$summary, json_encode($fields, JSON_UNESCAPED_UNICODE), json_encode($alerts, JSON_UNESCAPED_UNICODE), $model, $id]);

    return ['ok' => true, 'ai' => ['summary' => $summary, 'fields' => $fields, 'alerts' => $alerts, 'model' => $model]];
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

/* ===================== Rendez-vous (Module 5) ===================== */

/** True when a Google Calendar service account + calendar id are configured. */
function gcal_configured(): bool
{
    return setting('google_service_account_json') !== null && setting('google_calendar_id') !== null;
}

/** base64url (no padding) — used to build the service-account JWT. */
function b64url(string $s): string
{
    return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
}

/** Exchange the service-account key for a Google OAuth token (cached per request). */
function gcal_token(): ?string
{
    static $tok = null;
    if ($tok !== null) return $tok ?: null;
    $tok = false;
    $json = setting('google_service_account_json');
    if (!$json) return null;
    $sa = json_decode($json, true);
    if (!is_array($sa) || empty($sa['client_email']) || empty($sa['private_key'])) return null;
    if (!function_exists('openssl_sign')) return null;

    $now = time();
    $header = ['alg' => 'RS256', 'typ' => 'JWT'];
    $claim  = [
        'iss'   => $sa['client_email'],
        'scope' => 'https://www.googleapis.com/auth/calendar',
        'aud'   => 'https://oauth2.googleapis.com/token',
        'iat'   => $now,
        'exp'   => $now + 3600,
    ];
    $input = b64url((string) json_encode($header)) . '.' . b64url((string) json_encode($claim));
    $sig = '';
    if (!openssl_sign($input, $sig, (string) $sa['private_key'], OPENSSL_ALGO_SHA256)) return null;
    $jwt = $input . '.' . b64url($sig);

    $ch = curl_init('https://oauth2.googleapis.com/token');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion'  => $jwt,
        ]),
        CURLOPT_TIMEOUT        => 30,
    ]);
    $resp = curl_exec($ch);
    curl_close($ch);
    $data = json_decode((string) $resp, true);
    $tok = is_array($data) && !empty($data['access_token']) ? (string) $data['access_token'] : false;
    return $tok ?: null;
}

/** Create/update a Google Calendar event for an appointment. Returns [id,link] or null. */
/** Couleur Google (colorId 1..11) par candidat : choisie si définie, sinon auto (stable). */
function appt_color_id(?string $prospect): ?string
{
    $p = trim((string) $prospect);
    if ($p === '') return null;                       // pas de prospect → couleur par défaut de l'agenda
    $map = json_decode((string) setting('appt_colors'), true);
    if (is_array($map) && isset($map[$p]) && (int) $map[$p] >= 1 && (int) $map[$p] <= 11) return (string) (int) $map[$p];
    return (string) ((crc32(mb_strtolower($p)) % 11) + 1);   // couleur auto par défaut
}

/**
 * Crée/met à jour un événement dans un agenda Google.
 * @param ?string $calId Agenda cible (défaut : agenda principal des Paramètres).
 */
function gcal_push(array $appt, ?string $eventId, ?string $calId = null): ?array
{
    $tok = gcal_token();
    $calId = $calId ?? setting('google_calendar_id');
    if (!$tok || !$calId) return null;

    $tz = 'Europe/Brussels';
    $start = str_replace(' ', 'T', (string) $appt['starts_at']);
    $end   = !empty($appt['ends_at']) ? str_replace(' ', 'T', (string) $appt['ends_at']) : $start;
    $body = [
        'summary'     => (string) $appt['title'],
        'location'    => (string) ($appt['location'] ?? ''),
        'description' => trim((!empty($appt['prospect']) ? "Prospect : {$appt['prospect']}\n" : '') . (string) ($appt['notes'] ?? '')),
        'start'       => ['dateTime' => $start, 'timeZone' => $tz],
        'end'         => ['dateTime' => $end,   'timeZone' => $tz],
        'status'      => ($appt['status'] ?? '') === 'annule' ? 'cancelled' : 'confirmed',
    ];
    $color = appt_color_id($appt['prospect'] ?? null);
    if ($color !== null) $body['colorId'] = $color;
    $base = 'https://www.googleapis.com/calendar/v3/calendars/' . rawurlencode((string) $calId) . '/events';
    $url  = $eventId ? ($base . '/' . rawurlencode($eventId)) : $base;

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => $eventId ? 'PATCH' : 'POST',
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $tok, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS     => json_encode($body, JSON_UNESCAPED_UNICODE),
        CURLOPT_TIMEOUT        => 30,
    ]);
    $resp = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($code >= 400) return null;
    $data = json_decode((string) $resp, true);
    if (!is_array($data) || empty($data['id'])) return null;
    return ['id' => (string) $data['id'], 'link' => (string) ($data['htmlLink'] ?? '')];
}

/**
 * Crée ou met à jour un événement d'identifiant choisi. Google refuse un POST
 * sur un id existant (409) : on bascule alors en PATCH. C'est ce qui rend la
 * synchronisation des rappels idempotente — la relancer ne duplique rien.
 */
function gcal_upsert(string $eventId, array $body, ?string $calId = null): bool
{
    $tok = gcal_token();
    $calId = $calId ?? setting('google_calendar_id');
    if (!$tok || !$calId) return false;
    $base = 'https://www.googleapis.com/calendar/v3/calendars/' . rawurlencode((string) $calId) . '/events';
    $send = function (string $url, string $verb, array $payload) use ($tok): int {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $verb,
            CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $tok, 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_TIMEOUT        => 20,
        ]);
        curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $code;
    };
    $code = $send($base, 'POST', $body + ['id' => $eventId]);
    if ($code === 409 || $code === 400) {
        // Déjà présent (ou supprimé puis recréé) : on écrase son contenu.
        $code = $send($base . '/' . rawurlencode($eventId), 'PATCH', $body + ['status' => 'confirmed']);
    }
    return $code < 400;
}

/**
 * Remonte les rappels internes dans Google Agenda, groupés par jour ET par
 * priorité (choix client) : un jour à quarante-trois rappels ne doit pas
 * produire quarante-trois événements, sans quoi les vrais rendez-vous
 * deviennent introuvables.
 *
 * L'identifiant d'événement est déterministe (crmrap<AAAAMMJJ><priorité>), donc
 * la synchronisation se rejoue sans doublon. Les groupes disparus — tous les
 * rappels du jour traités — voient leur événement supprimé.
 */
function reminders_gcal_sync(): void
{
    if (!gcal_configured() || !setting('google_calendar_id')) return;
    if (setting('gcal_push_reminders') === '0') return;      // désactivé explicitement
    ensure_reminders_schema();
    try {
        $rows = db()->query("SELECT candidate, due_at, reason, priority, zone FROM crm_reminders WHERE status = 'ouvert' ORDER BY due_at, candidate")->fetchAll();
    } catch (Throwable $e) { return; }

    $tiers = [];
    foreach (priority_tiers() as $t) $tiers[$t['code']] = $t;
    // Couleurs Google (1-11) proches des pastilles du CRM.
    $colors = ['A' => '11', 'B' => '5', 'C' => '9', 'D' => '8'];

    $groups = [];
    foreach ($rows as $r) {
        $day = substr((string) $r['due_at'], 0, 10);
        $p = in_array((string) $r['priority'], ['A', 'B', 'C', 'D'], true) ? (string) $r['priority'] : '';
        $groups[$day . '|' . $p][] = $r;
    }

    $crm = trim((string) setting('site_url'));
    $seen = [];
    foreach ($groups as $key => $list) {
        [$day, $p] = explode('|', $key, 2);
        // Identifiant Google : minuscules a-v et chiffres uniquement.
        $eid = 'crmrap' . str_replace('-', '', $day) . ($p === '' ? 'x' : strtolower($p));
        $seen[] = $eid;
        $n = count($list);
        $label = $p === '' ? 'non classés' : mb_strtolower((string) ($tiers[$p]['label'] ?? $p)) . ' (' . $p . ')';
        $lines = [];
        foreach (array_slice($list, 0, 40) as $r) {
            $lines[] = '· ' . $r['candidate']
                . (trim((string) ($r['zone'] ?? '')) !== '' ? ' — ' . $r['zone'] : '')
                . ' (' . $r['reason'] . ')';
        }
        if ($n > 40) $lines[] = '… et ' . ($n - 40) . ' autres.';
        $body = [
            'summary' => '⏰ ' . $n . ' rappel' . ($n > 1 ? 's' : '') . ' · ' . $label,
            'description' => "Rappels internes L'Atelier By — aucun envoi au candidat.\n\n"
                . implode("\n", $lines)
                . ($crm !== '' ? "\n\nTraiter dans le CRM : " . rtrim($crm, '/') . '/crm/' : ''),
            'start' => ['dateTime' => $day . 'T09:00:00', 'timeZone' => 'Europe/Brussels'],
            'end'   => ['dateTime' => $day . 'T09:30:00', 'timeZone' => 'Europe/Brussels'],
            'transparency' => 'transparent',    // n'occupe pas le créneau
        ];
        if (isset($colors[$p])) $body['colorId'] = $colors[$p];
        gcal_upsert($eid, $body);
    }

    // Groupes disparus depuis le dernier passage : leur événement n'a plus lieu d'être.
    $prev = json_decode((string) (setting('gcal_reminder_events') ?? ''), true);
    if (is_array($prev)) {
        foreach ($prev as $old) {
            if (is_string($old) && !in_array($old, $seen, true)) gcal_delete($old);
        }
    }
    setting_put('gcal_reminder_events', json_encode(array_values($seen)));
}

/** Delete an appointment's Google Calendar event (best-effort). */
function gcal_delete(string $eventId, ?string $calId = null): void
{
    $tok = gcal_token();
    $calId = $calId ?? setting('google_calendar_id');
    if (!$tok || !$calId) return;
    $url = 'https://www.googleapis.com/calendar/v3/calendars/' . rawurlencode((string) $calId) . '/events/' . rawurlencode($eventId);
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST  => 'DELETE',
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $tok],
        CURLOPT_TIMEOUT        => 30,
    ]);
    curl_exec($ch);
    curl_close($ch);
}

/** Liste les agendas réellement accessibles au compte de service (id + rôle). */
function gcal_calendar_list(): array
{
    $tok = gcal_token();
    if (!$tok) return [];
    $ch = curl_init('https://www.googleapis.com/calendar/v3/users/me/calendarList?maxResults=250&minAccessRole=reader');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $tok],
        CURLOPT_TIMEOUT        => 30,
    ]);
    $resp = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $data = json_decode((string) $resp, true);
    if ($code < 200 || $code >= 300 || empty($data['items'])) return [];
    $out = [];
    foreach ($data['items'] as $it) {
        $out[] = ['id' => (string) ($it['id'] ?? ''), 'summary' => (string) ($it['summary'] ?? ''), 'accessRole' => (string) ($it['accessRole'] ?? '')];
    }
    return $out;
}

/** Teste un agenda : crée un événement de test puis le supprime. */
function gcal_probe(string $calId): array
{
    if (trim($calId) === '') return ['ok' => false, 'error' => "ID d'agenda vide."];
    $tok = gcal_token();
    if (!$tok) return ['ok' => false, 'error' => "Jeton Google refusé — vérifiez le compte de service (JSON) et l'activation de l'API Calendar."];
    $tz = 'Europe/Brussels';
    try {
        $s = new DateTime('now', new DateTimeZone($tz)); $s->modify('+1 day'); $s->setTime(9, 0);
        $e = clone $s; $e->modify('+15 minutes');
    } catch (Throwable $ex) { return ['ok' => false, 'error' => 'Erreur interne (date).']; }
    $body = [
        'summary'     => "Test connexion — L'Atelier By",
        'description' => 'Événement de test créé puis supprimé automatiquement par le CRM.',
        'start'       => ['dateTime' => $s->format('Y-m-d\TH:i:s'), 'timeZone' => $tz],
        'end'         => ['dateTime' => $e->format('Y-m-d\TH:i:s'), 'timeZone' => $tz],
    ];
    $ch = curl_init('https://www.googleapis.com/calendar/v3/calendars/' . rawurlencode($calId) . '/events');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $tok, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode($body, JSON_UNESCAPED_UNICODE), CURLOPT_TIMEOUT => 30,
    ]);
    $resp = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $data = json_decode((string) $resp, true);
    if ($code >= 200 && $code < 300 && !empty($data['id'])) {
        gcal_delete((string) $data['id'], $calId);   // nettoyage immédiat
        return ['ok' => true];
    }
    if ($code === 404) return ['ok' => false, 'error' => "Agenda introuvable — vérifiez l'ID et le partage avec le compte de service."];
    if ($code === 403) return ['ok' => false, 'error' => "Accès refusé — partagez l'agenda avec le compte de service (droit « Apporter des modifications »)."];
    return ['ok' => false, 'error' => (string) ($data['error']['message'] ?? ('Erreur HTTP ' . $code))];
}

/* ---- Signature électronique (DocuSign, JWT Grant) ---- */

function docusign_configured(): bool
{
    return (bool) (setting('docusign_integration_key') && setting('docusign_user_id')
        && setting('docusign_account_id') && setting('docusign_base_uri') && setting('docusign_private_key'));
}

/** URL de redirection à déclarer dans l'app DocuSign (retour après consentement). */
function docusign_redirect_uri(): string
{
    $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
    return $host !== '' ? 'https://' . $host . '/crm/' : 'https://www.docusign.com';
}

/** Lien de consentement JWT « une fois » : autorise l'app à impersonaliser l'utilisateur. */
function docusign_consent_url(): string
{
    $ik = setting('docusign_integration_key');
    if (!$ik) return '';
    $authBase = preg_replace('#^https?://#', '', trim((string) (setting('docusign_auth_base') ?: 'account-d.docusign.com')));
    return "https://$authBase/oauth/auth?" . http_build_query([
        'response_type' => 'code',
        'scope'         => 'signature impersonation',
        'client_id'     => $ik,
        'redirect_uri'  => docusign_redirect_uri(),
    ]);
}

/** Échange la clé RSA (JWT Grant) contre un jeton d'accès DocuSign. */
function docusign_token(?string &$err = null): ?string
{
    static $tok = null;
    if ($tok !== null) return $tok ?: null;
    $tok = false;
    $ik = setting('docusign_integration_key'); $uid = setting('docusign_user_id');
    $key = setting('docusign_private_key'); $authBase = setting('docusign_auth_base') ?: 'account-d.docusign.com';
    if (!$ik || !$uid || !$key) { $err = 'docusign_not_configured'; return null; }
    if (!function_exists('openssl_sign')) { $err = 'openssl_absent'; return null; }
    $authBase = preg_replace('#^https?://#', '', trim((string) $authBase));
    $now = time();
    $header = ['alg' => 'RS256', 'typ' => 'JWT'];
    $claim = ['iss' => $ik, 'sub' => $uid, 'aud' => $authBase, 'iat' => $now, 'exp' => $now + 3600, 'scope' => 'signature impersonation'];
    $input = b64url((string) json_encode($header)) . '.' . b64url((string) json_encode($claim));
    $sig = '';
    if (!openssl_sign($input, $sig, (string) $key, OPENSSL_ALGO_SHA256)) { $err = 'jwt_sign_failed'; return null; }
    $jwt = $input . '.' . b64url($sig);
    $ch = curl_init("https://$authBase/oauth/token");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt]),
        CURLOPT_TIMEOUT => 30,
    ]);
    $resp = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $data = json_decode((string) $resp, true);
    if (!empty($data['access_token'])) { $tok = (string) $data['access_token']; return $tok; }
    // consent_required : l'utilisateur doit autoriser l'app une première fois.
    $err = 'docusign_auth: ' . ($data['error'] ?? "http $code");
    return null;
}

/** Résout les octets + nom + extension d'un document (crm_documents ou crm_stage_files). */
function docusign_resolve_doc(array $b): ?array
{
    if (!empty($b['documentId'])) {
        $d = document_get((int) $b['documentId']);
        if (!$d) return null;
        $name = (string) ($d['name'] ?: 'document');
        if (!empty($d['fileUrl'])) {
            $path = __DIR__ . '/../uploads/documents/' . basename((string) $d['fileUrl']);
            if (!is_file($path)) return null;
            $ext = strtolower(pathinfo((string) $d['fileUrl'], PATHINFO_EXTENSION)) ?: 'pdf';
            return ['data' => (string) file_get_contents($path), 'name' => $name, 'ext' => $ext];
        }
        $html = (string) ($d['body'] ?? '');
        if (trim($html) === '') return null;
        return ['data' => "<!doctype html><meta charset=\"utf-8\">\n" . $html, 'name' => $name, 'ext' => 'html'];
    }
    if (!empty($b['stageFileId'])) {
        $st = db()->prepare('SELECT name, file_path FROM crm_stage_files WHERE id = ?');
        $st->execute([(int) $b['stageFileId']]);
        $r = $st->fetch();
        if (!$r) return null;
        $path = __DIR__ . '/../uploads/stage-files/' . basename((string) $r['file_path']);
        if (!is_file($path)) return null;
        $ext = strtolower(pathinfo((string) $r['file_path'], PATHINFO_EXTENSION)) ?: 'pdf';
        return ['data' => (string) file_get_contents($path), 'name' => (string) $r['name'], 'ext' => $ext];
    }
    return null;
}

/** Crée et envoie une enveloppe DocuSign pour signature. */
function docusign_send(array $b): array
{
    if (!docusign_configured()) out(['error' => 'docusign_not_configured'], 400);
    $email = trim((string) ($b['signerEmail'] ?? ''));
    $name = trim((string) ($b['signerName'] ?? '')) ?: $email;
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) out(['error' => 'bad_signer'], 422);
    $doc = docusign_resolve_doc($b);
    if (!$doc) out(['error' => 'document_introuvable'], 404);

    $err = null;
    $tok = docusign_token($err);
    if (!$tok) {
        $r = ['error' => $err ?: 'docusign_auth'];
        if ($err && strpos($err, 'consent_required') !== false) $r['consentUrl'] = docusign_consent_url();
        out($r, 502);
    }

    $baseUri = rtrim((string) setting('docusign_base_uri'), '/');
    $accountId = (string) setting('docusign_account_id');
    $subject = trim((string) ($b['subject'] ?? '')) ?: ('À signer : ' . $doc['name']);
    // Signataire = un candidat connu : l'objet de l'enveloppe dans sa langue
    // (l'objet par défaut « À signer : » partait en français pour tous).
    $langSign = candidate_lang_by_email($email);
    if ($langSign !== 'fr' && strpos($subject, 'À signer : ') === 0) {
        $subject = tr_ui('sign.objet', $langSign, ['doc' => mb_substr($subject, mb_strlen('À signer : '))]);
    }
    $envelope = [
        'emailSubject' => mb_substr($subject, 0, 100),
        'documents' => [[
            'documentBase64' => base64_encode($doc['data']),
            'name' => $doc['name'], 'fileExtension' => $doc['ext'], 'documentId' => '1',
        ]],
        'recipients' => ['signers' => [[
            'email' => $email, 'name' => $name, 'recipientId' => '1', 'routingOrder' => '1',
            'tabs' => ['signHereTabs' => [['documentId' => '1', 'pageNumber' => '1', 'xPosition' => '80', 'yPosition' => '700']]],
        ]]],
        'status' => 'sent',
    ];
    $ch = curl_init("$baseUri/restapi/v2.1/accounts/$accountId/envelopes");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $tok, 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => (string) json_encode($envelope), CURLOPT_TIMEOUT => 45,
    ]);
    $resp = curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    $data = json_decode((string) $resp, true);
    if ($code >= 200 && $code < 300 && !empty($data['envelopeId'])) {
        // Journalise l'envoi dans la messagerie (traçabilité).
        db()->prepare('INSERT INTO crm_messages (prospect, direction, channel, to_addr, subject, body, status, tags) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([
                isset($b['prospect']) && $b['prospect'] !== '' ? mb_substr((string) $b['prospect'], 0, 200) : null,
                'sortant', 'note', $email, 'Signature demandée — ' . $doc['name'],
                "Document « {$doc['name']} » envoyé à $name <$email> pour signature (DocuSign).", 'envoye', 'DocuSign,Signature',
            ]);
        return ['ok' => true, 'envelopeId' => (string) $data['envelopeId'], 'status' => (string) ($data['status'] ?? 'sent')];
    }
    return ['ok' => false, 'error' => $data['message'] ?? ('http ' . $code)];
}

/* ---- Web Push (VAPID, notifications même app fermée) ---- */

/** Récupère (ou génère) la paire de clés VAPID (EC P-256). */
function push_vapid(): ?array
{
    $pem = setting('vapid_private'); $pub = setting('vapid_public');
    if ($pem && $pub) return ['pem' => $pem, 'pub' => $pub];
    if (!function_exists('openssl_pkey_new')) return null;
    $res = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    if (!$res) return null;
    openssl_pkey_export($res, $pem);
    $d = openssl_pkey_get_details($res);
    $x = str_pad((string) ($d['ec']['x'] ?? ''), 32, "\x00", STR_PAD_LEFT);
    $y = str_pad((string) ($d['ec']['y'] ?? ''), 32, "\x00", STR_PAD_LEFT);
    $pub = b64url("\x04" . $x . $y);
    setting_put('vapid_private', $pem); setting_put('vapid_public', $pub);
    return ['pem' => $pem, 'pub' => $pub];
}

/** Signature ECDSA DER → format brut R||S (64 octets) pour JWS ES256. */
function der_to_raw_sig(string $der): string
{
    $o = 0;
    if (($der[$o++] ?? '') !== "\x30") return $der;
    $l = ord($der[$o++]); if ($l & 0x80) $o += ($l & 0x7f);
    $o++; $rl = ord($der[$o++]); $r = substr($der, $o, $rl); $o += $rl;
    $o++; $sl = ord($der[$o++]); $s = substr($der, $o, $sl);
    $r = str_pad(ltrim($r, "\x00"), 32, "\x00", STR_PAD_LEFT);
    $s = str_pad(ltrim($s, "\x00"), 32, "\x00", STR_PAD_LEFT);
    return substr($r, -32) . substr($s, -32);
}

/** JWT VAPID (ES256) pour l'origine d'un endpoint push. */
function push_jwt(string $aud): ?string
{
    $v = push_vapid(); if (!$v) return null;
    $header = ['typ' => 'JWT', 'alg' => 'ES256'];
    $claim = ['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => 'mailto:' . (setting('smtp_from') ?: 'admin@atelierby.be')];
    $input = b64url((string) json_encode($header)) . '.' . b64url((string) json_encode($claim));
    $der = '';
    if (!openssl_sign($input, $der, $v['pem'], OPENSSL_ALGO_SHA256)) return null;
    return $input . '.' . b64url(der_to_raw_sig($der));
}

/** Envoie une notification push (sans payload) à un endpoint ; renvoie le code HTTP. */
function webpush_send(string $endpoint): int
{
    $v = push_vapid(); if (!$v) return 0;
    $p = parse_url($endpoint);
    $aud = ($p['scheme'] ?? 'https') . '://' . ($p['host'] ?? '');
    $jwt = push_jwt($aud); if (!$jwt) return 0;
    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => '',
        CURLOPT_HTTPHEADER => ['Authorization: vapid t=' . $jwt . ', k=' . $v['pub'], 'TTL: 2419200', 'Urgency: normal', 'Content-Length: 0'],
        CURLOPT_TIMEOUT => 20,
    ]);
    curl_exec($ch); $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
    return $code;
}

/** Notifie tous les navigateurs abonnés ; purge les abonnements expirés. */
function webpush_broadcast(): int
{
    $sent = 0;
    foreach (db()->query('SELECT id, endpoint FROM crm_push_subs')->fetchAll() as $s) {
        $code = webpush_send((string) $s['endpoint']);
        if ($code === 404 || $code === 410) db()->prepare('DELETE FROM crm_push_subs WHERE id = ?')->execute([$s['id']]);
        elseif ($code >= 200 && $code < 300) $sent++;
    }
    return $sent;
}

/** Accept 'YYYY-MM-DD HH:MM', ISO 'YYYY-MM-DDTHH:MM[:SS]' → 'YYYY-MM-DD HH:MM:SS' or null. */
function normalize_dt($v): ?string
{
    $s = str_replace('T', ' ', trim((string) $v));
    if ($s === '') return null;
    if (!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $s)) return null;
    return strlen($s) === 16 ? $s . ':00' : $s;
}

/* ---- Rendez-vous : type + modalités d'accueil (Module #7/#8) ----
 * Type obligatoire (téléphone / visio / visite physique) et informations
 * pratiques : lien visioconférence, personne d'accueil et son téléphone.
 * Colonnes ajoutées au 1er appel (compatible MySQL 8 / MariaDB). */
function ensure_appt_meeting_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    $cols = [
        'appt_type'  => "ADD COLUMN appt_type  VARCHAR(20)  NOT NULL DEFAULT 'physique'",
        'meet_url'   => 'ADD COLUMN meet_url   VARCHAR(500) NULL',
        'host_name'  => 'ADD COLUMN host_name  VARCHAR(160) NULL',
        'host_email' => 'ADD COLUMN host_email VARCHAR(190) NULL',
        'host_phone' => 'ADD COLUMN host_phone VARCHAR(60)  NULL',
        'host_notified_at' => 'ADD COLUMN host_notified_at DATETIME NULL',
        // Invités : les personnes conviées EN PLUS du candidat — le conjoint,
        // un franchisé, un collègue. Une colonne JSON et non une table : la
        // liste est courte, elle n'a de sens que rattachée au rendez-vous, et
        // rien ne se cherche « par invité ».
        'guests'     => 'ADD COLUMN guests TEXT NULL',
    ];
    foreach ($cols as $name => $ddl) {
        try {
            $has = db()->query("SHOW COLUMNS FROM crm_appointments LIKE " . db()->quote($name))->fetch();
            if (!$has) db()->exec("ALTER TABLE crm_appointments $ddl");
        } catch (Throwable $e) { /* colonne déjà là / droits : sans gravité */ }
    }
}

/** Types de rendez-vous acceptés (le type est obligatoire). */
const APPT_TYPES = ['telephone', 'visio', 'physique'];
/** Libellé lisible d'un type de rendez-vous. */
function appt_type_label(?string $t): string
{
    switch ((string) $t) {
        case 'telephone': return 'Téléphone';
        case 'visio': return 'Visioconférence';
        default: return 'Visite physique';
    }
}

function appt_row(array $r): array
{
    return [
        'id'        => (int) $r['id'],
        'prospect'  => $r['prospect'],
        'title'     => $r['title'],
        'startsAt'  => $r['starts_at'],
        'endsAt'    => $r['ends_at'],
        'location'  => $r['location'],
        'notes'     => $r['notes'],
        'status'    => $r['status'],
        'gcalLink'  => $r['gcal_link'],
        'synced'    => !empty($r['gcal_event_id']),
        'createdBy' => $r['created_by'],
        // Type + modalités d'accueil (#7/#8)
        'apptType'  => (string) ($r['appt_type'] ?? 'physique'),
        'meetUrl'   => $r['meet_url'] ?? null,
        'hostName'  => $r['host_name'] ?? null,
        'hostEmail' => $r['host_email'] ?? null,
        'hostPhone' => $r['host_phone'] ?? null,
        'guests'    => appt_guests_read($r['guests'] ?? null),
    ];
}

/** Les invités d'un rendez-vous, toujours sous forme de liste. */
function appt_guests_read($json): array
{
    if (!is_string($json) || trim($json) === '') return [];
    $d = json_decode($json, true);
    if (!is_array($d)) return [];
    $out = [];
    foreach ($d as $g) {
        if (!is_array($g)) continue;
        $mail = strtolower(trim((string) ($g['email'] ?? '')));
        if (!filter_var($mail, FILTER_VALIDATE_EMAIL)) continue;
        $out[] = [
            'name' => mb_substr(trim((string) ($g['name'] ?? '')), 0, 160),
            'email' => $mail,
            'invitedAt' => (string) ($g['invitedAt'] ?? ''),
        ];
    }
    return $out;
}

/** All appointments, optionally filtered by prospect, newest first. */
function appts_all(array $q): array
{
    ensure_appt_meeting_schema();
    $sql = 'SELECT * FROM crm_appointments';
    $args = [];
    if (!empty($q['prospect'])) { $sql .= ' WHERE prospect = ?'; $args[] = (string) $q['prospect']; }
    $sql .= ' ORDER BY starts_at DESC, id DESC';
    $st = db()->prepare($sql);
    $st->execute($args);
    return array_map('appt_row', $st->fetchAll());
}

/** Insert/update an appointment; syncs to Google Calendar when configured. Returns id. */
/** E-mail du candidat (crm_candidates) à partir de son nom, ou null. */
function candidate_email(?string $name): ?string
{
    $n = trim((string) $name);
    if ($n === '') return null;
    $st = db()->prepare("SELECT email FROM crm_candidates WHERE name = ? AND email IS NOT NULL AND email <> '' ORDER BY id LIMIT 1");
    $st->execute([$n]);
    $e = $st->fetchColumn();
    return $e ? (string) $e : null;
}

/** Fabrique un fichier .ics (RFC 5545) pour un rendez-vous. */
/** Lien « Ajouter à Google Agenda » d'un RDV — rendu en bouton charte dans les e-mails. */
function appt_gcal_url(array $row): string
{
    try {
        $tz = new DateTimeZone('Europe/Brussels');
        $s = new DateTime((string) $row['starts_at'], $tz);
        $e = !empty($row['ends_at']) ? new DateTime((string) $row['ends_at'], $tz) : (clone $s)->modify('+1 hour');
        $fmt = fn (DateTime $d) => $d->format('Ymd\THis');
        return 'https://calendar.google.com/calendar/render?' . http_build_query([
            'action'   => 'TEMPLATE',
            'text'     => (string) (($row['title'] ?? '') ?: "Rendez-vous — L'Atelier By"),
            'dates'    => $fmt($s) . '/' . $fmt($e),
            'ctz'      => 'Europe/Brussels',
            'location' => (string) (($row['location'] ?? '') ?: ($row['meet_url'] ?? '')),
            'details'  => trim("Rendez-vous L'Atelier By" . (!empty($row['meet_url']) ? "\nVisioconférence : " . (string) $row['meet_url'] : '')),
        ]);
    } catch (Throwable $e) { return ''; }
}

/**
 * @param string $attendee Adresse de l'invité, quand le fichier accompagne une
 *   invitation. C'est la ligne ATTENDEE qui fait apparaître « Accepter /
 *   Refuser » dans Outlook et Gmail — sans elle, le fichier s'ouvre mais ne
 *   propose rien. Vide pour les envois au candidat, qui n'a rien à arbitrer.
 */
function appt_ics(array $row, string $organizer, string $attendee = '', string $lang = 'fr'): string
{
    $lang = tr_lang($lang);
    $tzUtc = new DateTimeZone('UTC');
    $tzBe  = new DateTimeZone('Europe/Brussels');
    $toUtc = function (string $dt) use ($tzBe, $tzUtc): string {
        try { $d = new DateTime($dt, $tzBe); } catch (Throwable $e) { $d = new DateTime('now', $tzUtc); }
        $d->setTimezone($tzUtc);
        return $d->format('Ymd\THis\Z');
    };
    $start = $toUtc((string) $row['starts_at']);
    $endRaw = !empty($row['ends_at']) ? (string) $row['ends_at'] : (string) $row['starts_at'];
    if (empty($row['ends_at'])) { // pas de fin → +1h
        try { $d = new DateTime((string) $row['starts_at'], $tzBe); $d->modify('+1 hour'); $d->setTimezone($tzUtc); $end = $d->format('Ymd\THis\Z'); }
        catch (Throwable $e) { $end = $start; }
    } else { $end = $toUtc($endRaw); }
    $cancelled = ($row['status'] ?? '') === 'annule';
    $uid = 'crm-appt-' . (int) $row['id'] . '@atelierby.be';
    $esc = fn (string $s) => preg_replace('/([,;\\\\])/', '\\\\$1', str_replace(["\r\n", "\n", "\r"], '\\n', $s));
    $desc = trim((string) ($row['notes'] ?? ''));
    $lines = [
        'BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//L\'Atelier By//CRM//FR', 'CALSCALE:GREGORIAN',
        'METHOD:' . ($cancelled ? 'CANCEL' : 'REQUEST'),
        'BEGIN:VEVENT',
        'UID:' . $uid,
        'SEQUENCE:' . ($cancelled ? 1 : 0),
        'DTSTAMP:' . gmdate('Ymd\THis\Z'),
        'DTSTART:' . $start,
        'DTEND:' . $end,
        // Le titre interne (« Étape — Nom », en français) ne va pas dans l'agenda
        // d'un candidat qui lit une autre langue : titre fixe dans sa langue.
        'SUMMARY:' . $esc($lang === 'fr' ? (string) $row['title'] : tr_ui('rdv.titre_ics', $lang)),
    ];
    // Lieu : pour une visio, le lien de connexion fait office de lieu.
    $place = (string) ($row['location'] ?? '');
    if (($row['appt_type'] ?? '') === 'visio' && !empty($row['meet_url'])) $place = (string) $row['meet_url'];
    if ($place !== '') $lines[] = 'LOCATION:' . $esc($place);
    // Description enrichie : type, modalités d'accueil, puis les notes.
    if ($lang === 'fr') {
        $head = 'Type : ' . appt_type_label($row['appt_type'] ?? null);
        if (!empty($row['meet_url'])) $head .= "\nLien visioconférence : " . (string) $row['meet_url'];
        if (!empty($row['host_name'])) $head .= "\nPersonne d'accueil : " . (string) $row['host_name'];
        if (!empty($row['host_phone'])) $head .= "\nTéléphone : " . (string) $row['host_phone'];
    } else {
        $head = tr_ui('rdv.type', $lang, ['type' => appt_type_label_lang($row['appt_type'] ?? null, $lang)]);
        if (!empty($row['meet_url'])) $head .= "\n" . (string) $row['meet_url'];
        if (!empty($row['host_name'])) $head .= "\n" . tr_ui('rdv.accueil', $lang, ['nom' => (string) $row['host_name']]);
        if (!empty($row['host_phone'])) $head .= "\n" . (string) $row['host_phone'];
        // Les notes pratiques sont écrites par l'équipe, en français.
        $desc = tr_text(db(), $desc, $lang);
    }
    $desc = $desc !== '' ? ($head . "\n\n" . $desc) : $head;
    if ($desc !== '') $lines[] = 'DESCRIPTION:' . $esc($desc);
    $lines[] = 'ORGANIZER:mailto:' . $organizer;
    if ($attendee !== '') {
        $lines[] = 'ATTENDEE;CUTYPE=INDIVIDUAL;ROLE=REQ-PARTICIPANT;PARTSTAT=NEEDS-ACTION;RSVP=TRUE:mailto:' . $attendee;
    }
    $lines[] = 'STATUS:' . ($cancelled ? 'CANCELLED' : 'CONFIRMED');
    $lines[] = 'END:VEVENT';
    $lines[] = 'END:VCALENDAR';
    return implode("\r\n", $lines) . "\r\n";
}

/** Type de rendez-vous dans une langue (fr = libellé historique). */
function appt_type_label_lang(?string $t, string $lang): string
{
    $lang = tr_lang($lang);
    if ($lang === 'fr' || !in_array($t, ['telephone', 'visio', 'physique'], true)) return appt_type_label($t);
    return tr_ui('rdv.type.' . $t, $lang);
}

/**
 * Envoie le RDV au candidat par e-mail avec pièce jointe .ics (best-effort),
 * dans SA langue : textes fixes du dictionnaire, date en toutes lettres
 * localisée, informations pratiques traduites.
 */
function appt_notify_candidate(array $row, array $annexIds = []): bool
{
    if (!smtp_configured()) return false;
    $to = candidate_email($row['prospect'] ?? null);
    if (!$to) return false;
    $lang = candidate_lang($row['prospect'] ?? null);
    $cancelled = ($row['status'] ?? '') === 'annule';
    $from = (string) setting('smtp_from');
    $ics = appt_ics($row, $from, '', $lang);
    // Annexes jointes : on le dit dans le corps (dictionnaire, dans sa langue).
    $phraseAnnexes = $annexIds && !$cancelled ? "\n\n" . tr_ui(count($annexIds) > 1 ? 'rdv.annexes' : 'rdv.annexe', $lang) : '';
    if ($lang === 'fr') {
        $when = '';
        try { $d = new DateTime((string) $row['starts_at'], new DateTimeZone('Europe/Brussels')); $when = $d->format('d/m/Y à H\hi'); } catch (Throwable $e) {}
        $subject = ($cancelled ? 'Rendez-vous annulé' : 'Votre rendez-vous') . ' — ' . (string) $row['title'];
        $body = $cancelled
            ? "Bonjour,\n\nLe rendez-vous « {$row['title']} »" . ($when ? " du $when" : '') . " est annulé.\n\nL'Atelier By"
            : "Bonjour,\n\nVoici votre rendez-vous : « {$row['title']} »" . ($when ? " le $when" : '') . '.'
                . "\nType : " . appt_type_label($row['appt_type'] ?? null)
                . (!empty($row['location']) ? "\nLieu : {$row['location']}" : '')
                . (!empty($row['meet_url']) ? "\nLien visioconférence : {$row['meet_url']}" : '')
                . (!empty($row['host_name']) ? "\nVous serez accueilli(e) par : {$row['host_name']}" : '')
                . (!empty($row['host_phone']) ? "\nTéléphone de contact : {$row['host_phone']}" : '')
                . $phraseAnnexes
                . "\n\nLe fichier joint (.ics) vous permet de l'ajouter à votre agenda en un clic.\n\nL'Atelier By";
    } else {
        $ts = strtotime((string) $row['starts_at']) ?: time();
        $quand = tr_date($ts, $lang);
        $subject = tr_ui($cancelled ? 'rdv.objet_annule' : 'rdv.objet', $lang, ['quand' => $quand]);
        $body = tr_ui('rdv.bonjour_seul', $lang) . "\n\n";
        if ($cancelled) {
            $body .= tr_ui('rdv.annule', $lang, ['quand' => $quand]);
        } else {
            $lieu = ($row['appt_type'] ?? '') === 'visio'
                ? (!empty($row['meet_url']) ? (string) $row['meet_url'] : tr_ui('rdv.lieu_visio', $lang))
                : (!empty($row['location']) ? (string) $row['location'] : tr_ui('rdv.lieu_apreciser', $lang));
            $body .= tr_ui('rdv.confirme', $lang, ['quand' => $quand])
                . "\n" . tr_ui('rdv.type', $lang, ['type' => appt_type_label_lang($row['appt_type'] ?? null, $lang)])
                . "\n" . tr_ui('rdv.lieu', $lang, ['lieu' => $lieu])
                . (!empty($row['host_name']) ? "\n" . tr_ui('rdv.accueil', $lang, ['nom' => (string) $row['host_name']]) : '')
                . (!empty($row['host_phone']) ? "\n" . (string) $row['host_phone'] : '')
                . $phraseAnnexes
                . "\n\n" . tr_ui('rdv.ics_joint', $lang);
        }
        $body .= "\n\n" . tr_ui('rdv.salutation', $lang);
    }
    $pj = [[
        'filename' => 'rendez-vous.ics',
        'mime'     => 'text/calendar; method=' . ($cancelled ? 'CANCEL' : 'REQUEST') . '; charset=utf-8',
        'data'     => $ics,
    ]];
    // Annexes de la bibliothèque choisies dans la fenêtre de rendez-vous.
    foreach ($annexIds as $did) { try { $pj = array_merge($pj, single_document_attachment((int) $did)); } catch (Throwable $e) {} }
    $err = null;
    $ok = smtp_send($to, $subject, $body, $err, $pj, mail_html_for($body, $lang));
    // La confirmation laisse sa trace dans le fil du candidat, comme tout envoi.
    try {
        db()->prepare('INSERT INTO crm_messages (prospect, direction, channel, to_addr, from_addr, subject, body, status, error, tags, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([(string) ($row['prospect'] ?? ''), 'sortant', 'email', $to, setting('smtp_from'), $subject, $body,
                       $ok ? 'envoye' : 'echec', $ok ? null : ($err ?: 'échec SMTP'), 'Rendez-vous', 'Rendez-vous']);
    } catch (Throwable $e) { /* la trace ne bloque pas l'envoi */ }
    return $ok;
}

/**
 * Prévient la personne d'accueil qu'un rendez-vous lui est confié (#9).
 * Reprend les informations du candidat, la date, l'heure, le type de rendez-vous,
 * les informations pratiques et joint le lien calendrier (.ics). Best-effort.
 */
function appt_notify_host(array $row, bool $force = false): void
{
    if (!smtp_configured()) return;
    $to = trim((string) ($row['host_email'] ?? ''));
    if ($to === '' || !filter_var($to, FILTER_VALIDATE_EMAIL)) return;
    // Notification INTERNE : si l'adresse saisie comme « accueil » est celle du
    // candidat (champ mal compris), on n'envoie pas — le candidat ne doit
    // jamais recevoir « Rendez-vous à assurer » avec ses propres coordonnées.
    $candAddr = strtolower(trim((string) (candidate_email($row['prospect'] ?? null) ?? '')));
    if ($candAddr !== '' && strtolower($to) === $candAddr) return;
    $cancelled = ($row['status'] ?? '') === 'annule';
    // Un seul envoi par RDV, sauf changement d'horaire/statut (force) ou annulation.
    if (!$force && !$cancelled && !empty($row['host_notified_at'])) return;

    $when = ''; $day = ''; $hour = '';
    try {
        $d = new DateTime((string) $row['starts_at'], new DateTimeZone('Europe/Brussels'));
        $day = $d->format('d/m/Y'); $hour = $d->format('H\hi'); $when = "$day à $hour";
    } catch (Throwable $e) {}
    $type = appt_type_label($row['appt_type'] ?? null);
    $prospect = trim((string) ($row['prospect'] ?? '')) ?: 'Candidat';
    $candEmail = candidate_email($row['prospect'] ?? null);
    $candPhone = null;
    try {
        $st = db()->prepare("SELECT phone FROM crm_candidates WHERE name = ? AND phone <> '' ORDER BY id LIMIT 1");
        $st->execute([(string) ($row['prospect'] ?? '')]);
        $candPhone = $st->fetchColumn() ?: null;
    } catch (Throwable $e) { /* colonne absente : sans gravité */ }

    $subject = ($cancelled ? 'Rendez-vous annulé' : 'Rendez-vous à assurer')
        . ' — ' . $prospect . ($when ? " · $when" : '');
    $lines = [];
    $lines[] = 'Bonjour ' . trim((string) ($row['host_name'] ?? '')) . ',';
    $lines[] = '';
    $lines[] = $cancelled
        ? "Le rendez-vous suivant, qui vous était confié, est annulé :"
        : "Un rendez-vous vous est confié :";
    $lines[] = '';
    $lines[] = '· Candidat : ' . $prospect;
    if ($candEmail) $lines[] = '· E-mail du candidat : ' . $candEmail;
    if ($candPhone) $lines[] = '· Téléphone du candidat : ' . $candPhone;
    $lines[] = '· Objet : ' . (string) $row['title'];
    if ($day) $lines[] = '· Date : ' . $day;
    if ($hour) $lines[] = '· Heure : ' . $hour;
    $lines[] = '· Type de rendez-vous : ' . $type;
    if (!empty($row['location'])) $lines[] = '· Lieu : ' . (string) $row['location'];
    if (!empty($row['meet_url'])) $lines[] = '· Lien visioconférence : ' . (string) $row['meet_url'];
    if (!empty($row['host_phone'])) $lines[] = '· Téléphone de contact : ' . (string) $row['host_phone'];
    if (!empty($row['notes'])) { $lines[] = ''; $lines[] = 'Informations pratiques :'; $lines[] = (string) $row['notes']; }
    $lines[] = '';
    $lines[] = $cancelled
        ? "Aucune action de votre part n'est nécessaire."
        : "Le fichier joint (.ics) vous permet de l'ajouter à votre agenda en un clic.";
    if (!$cancelled && ($gcal = appt_gcal_url($row)) !== '') {
        $lines[] = '';
        $lines[] = '👉 Ajouter à mon calendrier : ' . $gcal;
    }
    $lines[] = '';
    $lines[] = "L'Atelier By";
    $body = implode("\n", $lines);

    $err = null;
    $ics = appt_ics($row, (string) setting('smtp_from'));
    $ok = smtp_send($to, $subject, $body, $err, [[
        'filename' => 'rendez-vous.ics',
        'mime'     => 'text/calendar; method=' . ($cancelled ? 'CANCEL' : 'REQUEST') . '; charset=utf-8',
        'data'     => $ics,
    ]], mail_html_for($body));
    if ($ok && !$cancelled) {
        try { db()->prepare('UPDATE crm_appointments SET host_notified_at = NOW() WHERE id = ?')->execute([(int) $row['id']]); } catch (Throwable $e) {}
    }
    // Trace l'envoi dans la messagerie du CRM, rattaché au prospect.
    try {
        db()->prepare('INSERT INTO crm_messages (prospect, direction, channel, to_addr, subject, body, status, error, tags) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute([
                trim((string) ($row['prospect'] ?? '')) !== '' ? mb_substr((string) $row['prospect'], 0, 200) : null,
                'sortant', 'email', $to, $subject, $body,
                $ok ? 'envoye' : 'echec', $err, 'Rendez-vous,Accueil',
            ]);
    } catch (Throwable $e) { /* journalisation best-effort */ }
}

/* ==================== Relances & inactivité (par étape) ====================
 * La configuration vit sur l'ÉTAPE (crm_stages.fu_config, JSON) : chaque champ
 * absent/null hérite des défauts globaux (crm_settings.followup_defaults).
 * L'état de relance d'un candidat n'est PAS porté par crm_candidates (recréée
 * à chaque écriture d'état) : il se déduit du journal crm_followup_logs —
 * les relances comptées sont celles postérieures à l'entrée dans l'étape,
 * un changement d'étape remet donc naturellement le cycle à zéro. */

/**
 * Parcours : contacts ↔ candidats, et drapeaux d'étape.
 *
 * Une personne n'est pas un candidat tant qu'elle n'a pas passé l'appel : avant,
 * c'est un contact entrant. Le basculement se fait à la validation de l'étape
 * portant `is_bascule` — un DRAPEAU, jamais un numéro d'étape en dur, pour qu'il
 * survive au réordonnancement du parcours (voir /stages/remap).
 *
 * Les trois drapeaux d'étape vivent sur crm_stages et DOIVENT être relus/réécrits
 * par read_state()/write_state() : cette table est vidée et reconstruite à chaque
 * enregistrement, un drapeau oublié serait silencieusement perdu.
 */
function ensure_parcours_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        /* ---- documents reçus par étape ----
         * Cette table faisait partie du schéma initial mais n'était créée nulle
         * part dans le code : disparue du serveur, sa seule absence a rendu
         * /state impossible à composer et le CRM affichait zéro candidat sur
         * soixante-seize bien présents. Elle se répare donc d'elle-même comme
         * toutes les autres. La clé étrangère est tentée puis abandonnée si le
         * moteur la refuse : mieux vaut la table sans cascade que pas de table. */
        try {
        $has = (bool) db()->query("SHOW TABLES LIKE 'crm_candidate_docs'")->fetch();
        if (!$has) {
            $cols = 'id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                     candidate_id INT UNSIGNED NOT NULL,
                     stage_idx    INT UNSIGNED NOT NULL,
                     doc_name     VARCHAR(160) NOT NULL,
                     file_name    VARCHAR(200) NOT NULL,
                     received     TINYINT(1) NOT NULL DEFAULT 1,
                     uploaded_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP';
            try {
                db()->exec("CREATE TABLE IF NOT EXISTS crm_candidate_docs ($cols,
                    FOREIGN KEY (candidate_id) REFERENCES crm_candidates(id) ON DELETE CASCADE
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            } catch (Throwable $e) {
                db()->exec("CREATE TABLE IF NOT EXISTS crm_candidate_docs ($cols,
                    INDEX idx_cdoc_cand (candidate_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
            }
        }
        // Isolé : cette réparation ne doit jamais empêcher les migrations qui
        // suivent (le try du dessous couvre toute la fonction d'un seul bloc).
        } catch (Throwable $e) { /* la lecture reste tolérante en aval */ }

        // ---- drapeaux d'étape ----
        $has = (bool) db()->query("SHOW COLUMNS FROM crm_stages LIKE 'is_bascule'")->fetch();
        if (!$has) db()->exec('ALTER TABLE crm_stages ADD COLUMN is_bascule TINYINT(1) NOT NULL DEFAULT 0');
        // Étape dont on attend une action DU CANDIDAT (dossier à remettre,
        // formulaire à compléter) — l'équipe n'a rien à y faire qu'attendre.
        $has = (bool) db()->query("SHOW COLUMNS FROM crm_stages LIKE 'awaits_candidate'")->fetch();
        if (!$has) db()->exec('ALTER TABLE crm_stages ADD COLUMN awaits_candidate TINYINT(1) NOT NULL DEFAULT 0');
        // Étape qui déclenche la notification « dossier remis » (WhatsApp/SMS).
        $has = (bool) db()->query("SHOW COLUMNS FROM crm_stages LIKE 'triggers_dossier_notify'")->fetch();
        if (!$has) db()->exec('ALTER TABLE crm_stages ADD COLUMN triggers_dossier_notify TINYINT(1) NOT NULL DEFAULT 0');

        // ---- statut de la personne ----
        $has = (bool) db()->query("SHOW COLUMNS FROM crm_candidates LIKE 'person_status'")->fetch();
        if (!$has) db()->exec("ALTER TABLE crm_candidates ADD COLUMN person_status VARCHAR(16) NOT NULL DEFAULT 'contact'");
        $has = (bool) db()->query("SHOW COLUMNS FROM crm_candidates LIKE 'converted_at'")->fetch();
        if (!$has) db()->exec('ALTER TABLE crm_candidates ADD COLUMN converted_at DATETIME NULL');
        $has = (bool) db()->query("SHOW COLUMNS FROM crm_candidates LIKE 'converted_by'")->fetch();
        if (!$has) db()->exec("ALTER TABLE crm_candidates ADD COLUMN converted_by VARCHAR(160) NOT NULL DEFAULT ''");

        // ---- amorçage unique ----
        // Sans drapeau posé, la bascule tombe après la 2e étape (l'appel), ce
        // qui est la règle métier par défaut. Un seul amorçage : si l'équipe
        // déplace ensuite le drapeau, on ne le repose pas par-dessus.
        if (!setting('parcours_seeded')) {
            $hasFlag = (int) db()->query('SELECT COUNT(*) FROM crm_stages WHERE is_bascule = 1')->fetchColumn();
            if ($hasFlag === 0) {
                db()->exec('UPDATE crm_stages SET is_bascule = 1 WHERE position = 1');
            }
            // Rattrapage du statut : tout le monde au-delà de l'étape de bascule
            // est déjà un candidat. converted_at n'est qu'une approximation
            // (dernier changement d'étape) — l'historique exact n'existait pas.
            $bidx = crm_bascule_idx();
            $st = db()->prepare(
                "UPDATE crm_candidates
                    SET person_status = 'candidat',
                        converted_at = COALESCE(converted_at, stage_changed_at, created_at)
                  WHERE stage_idx > ?"
            );
            $st->execute([$bidx]);
            setting_put('parcours_seeded', '1');
        }
    } catch (Throwable $e) { /* colonnes déjà là / droits : sans gravité */ }
}

/**
 * Clé d'identité d'une personne : l'e-mail quand il existe, sinon le nom —
 * même règle que la préservation des orphelins dans write_state(), pour que
 * les deux mécanismes désignent toujours la même fiche.
 */
function crm_person_key(?string $email, ?string $name): string
{
    $e = strtolower(trim((string) $email));
    if ($e !== '') return 'e:' . $e;
    return 'n:' . mb_strtolower(trim((string) $name));
}

/**
 * Index (0-based) de l'étape de bascule contact → candidat.
 * Défaut prudent : 1 (la 2e étape) si aucun drapeau n'est posé.
 */
function crm_bascule_idx(): int
{
    try {
        $row = db()->query('SELECT position FROM crm_stages WHERE is_bascule = 1 ORDER BY position LIMIT 1')->fetchColumn();
        if ($row !== false && $row !== null) return (int) $row;
    } catch (Throwable $e) { /* table pas encore migrée */ }
    return 1;
}

function ensure_followup_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        $has = (bool) db()->query("SHOW COLUMNS FROM crm_stages LIKE 'fu_config'")->fetch();
        if (!$has) db()->exec('ALTER TABLE crm_stages ADD COLUMN fu_config TEXT NULL');
        $has = (bool) db()->query("SHOW COLUMNS FROM crm_candidates LIKE 'last_activity_at'")->fetch();
        if (!$has) db()->exec('ALTER TABLE crm_candidates ADD COLUMN last_activity_at DATETIME NULL');
        $has = (bool) db()->query("SHOW COLUMNS FROM crm_candidates LIKE 'auto_archived'")->fetch();
        if (!$has) db()->exec('ALTER TABLE crm_candidates ADD COLUMN auto_archived TINYINT(1) NOT NULL DEFAULT 0');
        // Rattrapage, une seule fois : jusqu'ici, envoyer un e-mail à un
        // candidat ne touchait pas sa date d'activité. Des mois d'échanges
        // réels n'ont donc laissé aucune trace dans le compteur, et les fiches
        // affichent « n jours sans mouvement » sous des messages récents.
        // On répare depuis les messages, qui eux ont toujours été datés.
        if (!setting('activite_rattrapee_v1')) {
            try {
                db()->exec("UPDATE crm_candidates c
                    JOIN (SELECT prospect, MAX(created_at) AS dernier FROM crm_messages WHERE prospect IS NOT NULL AND prospect <> '' GROUP BY prospect) m
                      ON m.prospect = c.name
                    SET c.last_activity_at = m.dernier
                    WHERE c.last_activity_at IS NULL OR c.last_activity_at < m.dernier");
                setting_put('activite_rattrapee_v1', '1');
            } catch (Throwable $e) { /* best-effort : un rattrapage raté ne bloque rien */ }
        }
        db()->exec("CREATE TABLE IF NOT EXISTS crm_followup_logs (
            id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            candidate   VARCHAR(160) NOT NULL,
            stage_idx   SMALLINT NOT NULL,
            stage_label VARCHAR(160) NOT NULL DEFAULT '',
            event       VARCHAR(30) NOT NULL,          -- relance | archivage | reactivation | annulation
            reminder_no SMALLINT NOT NULL DEFAULT 0,
            trigger_by  VARCHAR(20) NOT NULL DEFAULT 'auto',
            entered_at  DATETIME NULL,                 -- entrée dans l'étape au moment de l'évènement
            payload     TEXT NULL,
            created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_fu_cand (candidate),
            UNIQUE KEY uq_fu_once (candidate, stage_idx, event, reminder_no, entered_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    } catch (Throwable $e) { /* déjà appliquée / droits : sans gravité */ }
}

/** Défauts globaux des relances (surchageables clé par clé dans chaque étape). */
function followup_defaults(): array
{
    $base = [
        'enabled' => false,                 // (a) désactivé par défaut : on active étape par étape
        'delayDays' => 5,                   // délai avant la 1re relance
        'max' => 1,                         // nombre de relances
        'intervalDays' => 5,                // entre deux relances
        'archiveDays' => 21,                // inactivité après la dernière relance → archivage
        'archiveReason' => "Pas d'activité depuis 21 jours",
        'subject' => 'Où en êtes-vous, {prenom} ?',
        'body' => "Bonjour {prenom},\n\nNous restons sans nouvelle de votre part à l'étape « {etape} » de votre candidature. Votre dossier nous intéresse toujours — dites-nous simplement où vous en êtes.\n\nÀ très vite,\nL'équipe L'Atelier By",
        'notifyConsultant' => false,        // copie au recruteur (Paramètres → Contacts)
        'businessDays' => false,            // jours ouvrés plutôt que calendaires
        'runHour' => 8,                     // heure du passage quotidien (Europe/Brussels)
        'excludedStatuses' => ['Converti'], // leadStatus jamais relancés/archivés
        'documentId' => 0,                  // document joint à la relance (0 = aucun)
    ];
    $raw = setting('followup_defaults');
    if ($raw) {
        $ov = json_decode($raw, true);
        if (is_array($ov)) foreach ($ov as $k => $v) if ($v !== null && array_key_exists($k, $base)) $base[$k] = $v;
    }
    return $base;
}

/** Réglages effectifs d'une étape : défauts ⊕ surcharges non-null de fu_config. */
function followup_cfg(?string $fuJson, array $defaults): array
{
    $cfg = $defaults;
    if ($fuJson) {
        $ov = json_decode($fuJson, true);
        if (is_array($ov)) foreach ($ov as $k => $v) if ($v !== null && $v !== '' && array_key_exists($k, $cfg)) $cfg[$k] = $v;
    }
    return $cfg;
}

/** Jours écoulés entre deux dates — calendaires, ou ouvrés (lun-ven) si demandé. */
function followup_days_between(DateTime $from, DateTime $to, bool $businessDays): int
{
    if ($to <= $from) return 0;
    if (!$businessDays) return (int) $from->diff($to)->format('%a');
    $d = (clone $from)->setTime(0, 0);
    $end = (clone $to)->setTime(0, 0);
    $n = 0;
    while ($d < $end) {
        $d->modify('+1 day');
        if ((int) $d->format('N') <= 5) $n++;
    }
    return $n;
}

/** Dernière activité EFFECTIVE d'un candidat : max(fiche [notes/appels/docs,
 *  côté client], e-mail ENTRANT, réponse questionnaire, RDV créé, entrée
 *  d'étape, création) — sources serveur relevées à la volée. */
function followup_activity(array $c, DateTimeZone $tz): DateTime
{
    $best = null;
    $take = function ($s) use (&$best, $tz) {
        if (!$s) return;
        try { $d = new DateTime((string) $s, $tz); if (!$best || $d > $best) $best = $d; } catch (Throwable $e) { /* format */ }
    };
    $take($c['created_at'] ?? null);
    $take($c['stage_changed_at'] ?? null);
    $take($c['last_activity_at'] ?? null);
    try { $st = db()->prepare("SELECT MAX(created_at) FROM crm_messages WHERE prospect = ? AND direction = 'entrant'"); $st->execute([$c['name']]); $take($st->fetchColumn()); } catch (Throwable $e) {}
    try { $st = db()->prepare('SELECT MAX(created_at) FROM crm_appointments WHERE prospect = ?'); $st->execute([$c['name']]); $take($st->fetchColumn()); } catch (Throwable $e) {}
    if (!empty($c['email'])) {
        try { $st = db()->prepare('SELECT MAX(submitted_at) FROM crm_form_answers WHERE email = ?'); $st->execute([strtolower(trim((string) $c['email']))]); $take($st->fetchColumn()); } catch (Throwable $e) {}
    }
    return $best ?: new DateTime('now', $tz);
}

/** Variables {clé} / {{clé}} des e-mails de relance (résolution côté serveur). */
function followup_apply_vars(string $tpl, array $vars): string
{
    return preg_replace_callback('/\{\{?\s*([\w.-]+)\s*\}?\}/', fn ($m) => array_key_exists($m[1], $vars) ? $vars[$m[1]] : $m[0], $tpl);
}

/**
 * Moteur de relance & d'archivage automatique — accroché au cron (/cron/fetch,
 * déjà appelé toutes les 5 min). Idempotent : au plus UN passage par jour
 * (followup_last_run) à partir de l'heure configurée, et unicité en base
 * (candidat, étape, n° de relance, entrée d'étape) contre toute double relance.
 * $dry = simulation complète (rien n'est envoyé ni écrit), groupée par étape.
 */
/**
 * Rappel envoyé AVANT l'échéance d'une étape (« il vous reste 3 jours »).
 *
 * Distinct des relances : celles-ci partent APRÈS un silence et constatent le
 * retard ; celui-ci le devance. Un seul envoi par passage dans l'étape —
 * garanti par la clé unique du journal, pas par un contrôle applicatif qui
 * laisserait passer deux exécutions simultanées du cron.
 *
 * Renvoie true si le rappel vient d'être posé (et donc envoyé).
 */
function stage_pre_remind(array $c, int $sidx, array $stage, DateTime $entered, DateTime $due): bool
{
    $name = (string) ($c['name'] ?? '');
    if ($name === '') return false;
    // Le journal fait office de verrou : si la ligne existe déjà, on sort.
    try {
        $ins = db()->prepare(
            "INSERT IGNORE INTO crm_followup_logs (candidate, stage_idx, stage_label, event, reminder_no, trigger_by, entered_at, payload)
             VALUES (?,?,?,'rappel_echeance',0,'auto',?,?)"
        );
        $ins->execute([$name, $sidx, (string) $stage['name'], $entered->format('Y-m-d H:i:s'),
            json_encode(['due' => $due->format('Y-m-d')], JSON_UNESCAPED_UNICODE)]);
        if ($ins->rowCount() === 0) return false;      // déjà envoyé pour ce passage
    } catch (Throwable $e) { return false; }

    $first = trim(explode(' ', trim($name))[0] ?? '');
    $vars = ['{prenom}' => $first, '{nom}' => $name, '{etape}' => (string) $stage['name'], '{zone}' => (string) ($c['zone'] ?? '')];
    $body = trim((string) ($stage['remind_body'] ?? ''));
    if ($body === '') $body = "Bonjour {prenom},\n\nIl vous reste quelques jours pour finaliser l'étape « {etape} ».\n\nL'équipe L'Atelier By";
    $body = strtr($body, $vars);
    $subject = trim((string) ($stage['remind_subject'] ?? '')) ?: ('Rappel — ' . (string) $stage['name']);
    $subject = strtr($subject, $vars);

    $email = trim((string) ($c['email'] ?? ''));
    if ((int) ($stage['remind_email'] ?? 1) === 1 && $email !== '' && smtp_configured()) {
        msg_create([
            'prospect' => $name, 'direction' => 'sortant', 'channel' => 'email', 'to' => $email,
            'subject' => $subject, 'body' => $body, 'tags' => ['Rappel', 'Étape', (string) $stage['name']],
        ], 'Rappel automatique');
    }
    // Message court : même texte, sans objet — un SMS n'en a pas.
    $phone = trim((string) ($c['phone'] ?? ''));
    if ($phone !== '' && sms_configured()) {
        if ((int) ($stage['remind_sms'] ?? 0) === 1) sms_api_send($phone, $body, false);
        if ((int) ($stage['remind_whatsapp'] ?? 0) === 1) sms_api_send($phone, $body, true);
    }
    audit_log('stage_pre_remind', 'candidate', $name, ['stage' => (string) $stage['name'], 'due' => $due->format('Y-m-d')]);
    return true;
}

/**
 * Relances automatiques — DÉSACTIVÉES (décision client).
 *
 * Le seul e-mail qu'un candidat reçoit est celui de son étape, et il ne part
 * qu'après relecture. Une relance partait toute seule, avec son propre texte,
 * sans que personne ne la voie : c'était un second système d'envoi pour un
 * seul parcours. Le moteur ne fait plus rien — le corps est conservé pour
 * l'historique des logs déjà écrits, mais il rend la main immédiatement.
 */
function followup_run(bool $dry = false, bool $force = false): array
{
    return ['skipped' => 'disabled', 'sent' => 0, 'archived' => 0, 'candidates' => []];
}

/** @deprecated Conservé pour référence — plus jamais appelé (voir followup_run). */
function followup_run_ancien(bool $dry = false, bool $force = false): array
{
    ensure_followup_schema();
    $tz = new DateTimeZone('Europe/Brussels');
    $now = new DateTime('now', $tz);
    $defaults = followup_defaults();
    if (!$dry && !$force) {
        if ((int) $now->format('G') < (int) $defaults['runHour']) return ['skipped' => 'before_run_hour'];
        if (setting('followup_last_run') === $now->format('Y-m-d')) return ['skipped' => 'already_ran'];
    }
    try {
        $stages = db()->query('SELECT position, name, fu_config, duration_days, remind_days, remind_email, remind_sms, remind_whatsapp, remind_subject, remind_body FROM crm_stages ORDER BY position')->fetchAll();
        $cands = db()->query('SELECT * FROM crm_candidates WHERE closed = 0')->fetchAll();
    } catch (Throwable $e) { return ['error' => 'unavailable']; }
    $byPos = [];
    foreach ($stages as $s) $byPos[(int) $s['position']] = $s;
    $out = ['dry' => $dry, 'reminded' => [], 'archived' => [], 'preRemind' => [], 'byStage' => []];
    $changed = false;
    foreach ($cands as $c) {
        $sidx = (int) $c['stage_idx'];
        $stage = $byPos[$sidx] ?? null;
        if (!$stage) continue;
        $cfg = followup_cfg($stage['fu_config'] ?? null, $defaults);
        $entered = null;
        try { $entered = new DateTime((string) ($c['stage_changed_at'] ?: $c['created_at']), $tz); } catch (Throwable $e) { continue; }
        // Rappel AVANT l'échéance de l'étape. Indépendant des relances :
        // couper les relances (qui constatent un retard) ne doit pas couper le
        // rappel (qui l'évite). Un seul envoi par passage dans l'étape.
        $rd = (int) ($stage['remind_days'] ?? 0);
        $dur = ($stage['duration_days'] ?? null) !== null ? (int) $stage['duration_days'] : 0;
        if ($rd > 0 && $dur > 0) {
            $due = (clone $entered)->modify('+' . $dur . ' days');
            $fire = (clone $due)->modify('-' . $rd . ' days');
            if ($now >= $fire && $now < $due) {
                if ($dry) {
                    $out['preRemind'][] = ['candidate' => (string) $c['name'], 'stage' => (string) $stage['name'], 'due' => $due->format('Y-m-d')];
                } elseif (stage_pre_remind($c, $sidx, $stage, $entered, $due)) {
                    $out['preRemind'][] = ['candidate' => (string) $c['name'], 'stage' => (string) $stage['name'], 'due' => $due->format('Y-m-d')];
                    $changed = true;
                }
            }
        }
        if (empty($cfg['enabled'])) continue;
        if (in_array((string) ($c['lead_status'] ?? ''), (array) $cfg['excludedStatuses'], true)) continue;
        // Toute activité relance le cycle : les relances comptées sont celles
        // postérieures à la dernière activité (et à l'entrée dans l'étape).
        $activity = followup_activity($c, $tz);
        $actRef = $activity > $entered ? $activity : $entered;
        $count = 0; $lastRem = null;
        try {
            $st = db()->prepare("SELECT COUNT(*) AS n, MAX(created_at) AS last FROM crm_followup_logs WHERE candidate = ? AND stage_idx = ? AND event = 'relance' AND created_at >= ?");
            $st->execute([(string) $c['name'], $sidx, $actRef->format('Y-m-d H:i:s')]);
            $r = $st->fetch();
            $count = (int) ($r['n'] ?? 0);
            if (!empty($r['last'])) $lastRem = new DateTime((string) $r['last'], $tz);
        } catch (Throwable $e) { continue; }
        $bd = !empty($cfg['businessDays']);
        $stg = &$out['byStage'];
        $key = $sidx . ' · ' . (string) $stage['name'];
        if (!isset($stg[$key])) $stg[$key] = ['stageIdx' => $sidx, 'stage' => (string) $stage['name'], 'reminded' => [], 'archived' => []];
        $entry = ['candidate' => (string) $c['name'], 'email' => (string) ($c['email'] ?? '')];
        if ($count < (int) $cfg['max'] && !empty($c['email'])) {
            // Relance n° count+1 : délai depuis la dernière relance de ce cycle,
            // sinon depuis la dernière activité.
            $ref = $lastRem ?: $actRef;
            $need = $count === 0 ? (int) $cfg['delayDays'] : (int) $cfg['intervalDays'];
            if (followup_days_between($ref, $now, $bd) >= max(1, $need)) {
                $no = $count + 1;
                $entry['reminderNo'] = $no;
                if (!$dry && followup_send_reminder($c, $sidx, (string) $stage['name'], $no, $cfg, $entered)) {
                    $out['reminded'][] = $entry; $stg[$key]['reminded'][] = $entry; $changed = true;
                } elseif ($dry) { $stg[$key]['reminded'][] = $entry; $out['reminded'][] = $entry; }
            }
        } elseif ($count >= (int) $cfg['max']) {
            // Toutes les relances sont parties : archivage après N jours sans activité.
            $ref = ($lastRem && $lastRem > $actRef) ? $lastRem : $actRef;
            if (followup_days_between($ref, $now, $bd) >= max(1, (int) $cfg['archiveDays'])) {
                if (!$dry && followup_archive($c, $sidx, (string) $stage['name'], $cfg, $entered)) {
                    $out['archived'][] = $entry; $stg[$key]['archived'][] = $entry; $changed = true;
                } elseif ($dry) { $stg[$key]['archived'][] = $entry; $out['archived'][] = $entry; }
            }
        }
    }
    if (!$dry) {
        setting_put('followup_last_run', $now->format('Y-m-d'));
        if ($changed) crm_bump_state_rev();   // les onglets ouverts rechargent
    }
    return $out;
}

/** Le compte à rebours des relances, par candidat : dans combien de jours part
 *  la prochaine relance (ou l'archivage) ? Même logique que followup_run, sans
 *  rien envoyer — pour l'affichage « ⏰ J-x » du pipeline (uniquement les
 *  étapes où les relances sont actives). */
function followup_next(): array
{
    ensure_followup_schema();
    $tz = new DateTimeZone('Europe/Brussels');
    $now = new DateTime('now', $tz);
    $defaults = followup_defaults();
    try {
        $stages = db()->query('SELECT position, name, fu_config FROM crm_stages ORDER BY position')->fetchAll();
        $cands = db()->query('SELECT * FROM crm_candidates WHERE closed = 0')->fetchAll();
    } catch (Throwable $e) { return []; }
    $byPos = [];
    foreach ($stages as $s) $byPos[(int) $s['position']] = $s;
    $outv = [];
    foreach ($cands as $c) {
        $stage = $byPos[(int) $c['stage_idx']] ?? null;
        if (!$stage) continue;
        $cfg = followup_cfg($stage['fu_config'] ?? null, $defaults);
        if (empty($cfg['enabled']) || empty($c['email'])) continue;
        if (in_array((string) ($c['lead_status'] ?? ''), (array) $cfg['excludedStatuses'], true)) continue;
        try { $entered = new DateTime((string) ($c['stage_changed_at'] ?: $c['created_at']), $tz); } catch (Throwable $e) { continue; }
        $activity = followup_activity($c, $tz);
        $actRef = $activity > $entered ? $activity : $entered;
        try {
            $st = db()->prepare("SELECT COUNT(*) AS n, MAX(created_at) AS last FROM crm_followup_logs WHERE candidate = ? AND stage_idx = ? AND event = 'relance' AND created_at >= ?");
            $st->execute([(string) $c['name'], (int) $c['stage_idx'], $actRef->format('Y-m-d H:i:s')]);
            $r = $st->fetch();
        } catch (Throwable $e) { continue; }
        $count = (int) ($r['n'] ?? 0);
        $lastRem = !empty($r['last']) ? new DateTime((string) $r['last'], $tz) : null;
        $bd = !empty($cfg['businessDays']);
        if ($count < (int) $cfg['max']) {
            $ref = $lastRem ?: $actRef;
            $need = max(1, $count === 0 ? (int) $cfg['delayDays'] : (int) $cfg['intervalDays']);
            $days = max(0, $need - followup_days_between($ref, $now, $bd));
            $outv[(string) $c['name']] = ['event' => 'relance', 'no' => $count + 1, 'days' => $days, 'ouvres' => $bd];
        } else {
            $ref = ($lastRem && $lastRem > $actRef) ? $lastRem : $actRef;
            $days = max(0, max(1, (int) $cfg['archiveDays']) - followup_days_between($ref, $now, $bd));
            $outv[(string) $c['name']] = ['event' => 'archivage', 'no' => $count, 'days' => $days, 'ouvres' => $bd];
        }
    }
    return $outv;
}

/** Réémet un accès portail (mot de passe temporaire) pour un deeplink connecté —
 *  même logique que la route /candidates/portal-access, déclenchée par le moteur. */
function followup_portal_password(string $email, array $c): string
{
    $first = trim((string) ($c['first_name'] ?? ''));
    $last  = trim((string) ($c['last_name'] ?? ''));
    if ($first === '' && $last === '') {
        $whole = trim((string) ($c['name'] ?? ''));
        $sp = mb_strpos($whole, ' ');
        $first = $sp === false ? $whole : mb_substr($whole, 0, $sp);
        $last  = $sp === false ? '' : trim(mb_substr($whole, $sp + 1));
    }
    if ($first === '' && $last === '') return '';
    $pw = crm_temp_password();
    try {
        $st = db()->prepare('SELECT id FROM cd_candidates WHERE email = ? LIMIT 1');
        $st->execute([$email]);
        $pid = $st->fetchColumn();
        if ($pid) {
            db()->prepare('UPDATE cd_candidates SET password_hash = ? WHERE id = ?')
                ->execute([password_hash($pw, PASSWORD_BCRYPT), (int) $pid]);
        } else {
            db()->prepare(
                'INSERT INTO cd_candidates
                   (first_name,last_name,email,password_hash,zone,level,current_step,completion,applied_on,interlocutor)
                 VALUES (?,?,?,?,?,1,1,20,CURDATE(),?)'
            )->execute([
                mb_substr($first, 0, 80), mb_substr($last, 0, 80), $email,
                password_hash($pw, PASSWORD_BCRYPT),
                mb_substr(trim((string) ($c['zone'] ?? '')) ?: 'En attente', 0, 120),
                'Automatisation',
            ]);
        }
        audit_log('portal_access_issued', 'candidate', $email, ['created' => !$pid, 'via' => 'relance']);
        return $pw;
    } catch (Throwable $e) { return ''; }
}

/**
 * Lien du questionnaire pour un e-mail.
 *
 * L'ancien lien portait l'adresse du candidat et son mot de passe de portail
 * (« #form=4&u=…&k=… »). Deux défauts : il s'affiche en clair dans le message,
 * et surtout le mot de passe est RÉGÉNÉRÉ à chaque préparation d'e-mail —
 * relire un modèle à l'écran suffisait donc à casser le lien déjà envoyé. Un
 * candidat qui cliquait le lendemain tombait sur l'écran de connexion.
 *
 * On émet à la place un jeton nominatif à durée limitée (crm_form_tokens),
 * comme les liens « questionnaire public » : il ouvre le formulaire, il ne
 * touche à aucun mot de passe, et les liens déjà partis restent valables.
 * Rend '' si le jeton n'a pas pu être créé — l'appelant n'ajoute alors rien.
 */
function form_mail_link(int $formId, string $email, string $candidate, int $days = 60): string
{
    ensure_forms_schema();
    // Même fabrique que l'accusé automatique de la page franchise (lib/formulaires.php).
    return form_lien_public(db(), $formId, $email, $candidate, crm_portal_url(), 'E-mail automatique', $days);
}

/** Envoie UNE relance (unicité garantie en base) + journal Messagerie + log. */
/**
 * Pièce jointe optionnelle d'une relance : un document de la bibliothèque,
 * choisi dans « Relance & inactivité ». Garde-fou volontairement strict — un
 * document personnalisé appartenant à UN autre candidat n'est jamais joint,
 * même si l'id est configuré ; seuls les documents génériques (sans prospect)
 * ou ceux du candidat relancé partent en pièce jointe.
 */
function followup_attachments(array $cfg, array $c): array
{
    // La priorité l'emporte (décision client) : si le candidat est classé dans
    // une priorité qui porte déjà un document, la relance d'étape n'attache pas
    // le sien — sans quoi la même brochure partirait deux fois.
    $tier = priority_tier((string) ($c['priority'] ?? ''));
    if ($tier && (int) $tier['documentId'] > 0) return [];
    $id = isset($cfg['documentId']) ? (int) $cfg['documentId'] : 0;
    if ($id <= 0) return [];
    try {
        $st = db()->prepare('SELECT prospect FROM crm_documents WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row) return [];
        $owner = trim((string) ($row['prospect'] ?? ''));
        if ($owner !== '' && $owner !== trim((string) $c['name'])) return [];
        return single_document_attachment($id);
    } catch (Throwable $e) { return []; }
}

function followup_send_reminder(array $c, int $sidx, string $stageName, int $no, array $cfg, DateTime $entered): bool
{
    try {
        db()->prepare("INSERT INTO crm_followup_logs (candidate, stage_idx, stage_label, event, reminder_no, trigger_by, entered_at, payload) VALUES (?,?,?,'relance',?,?,?,?)")
            ->execute([(string) $c['name'], $sidx, $stageName, $no, 'auto', $entered->format('Y-m-d H:i:s'),
                json_encode(['subject' => $cfg['subject'], 'documentId' => (int) ($cfg['documentId'] ?? 0)], JSON_UNESCAPED_UNICODE)]);
    } catch (Throwable $e) { return false; }   // doublon (contrainte d'unicité) : rien à faire
    $first = trim(explode(' ', trim((string) $c['name']))[0] ?? '');
    $vars = [
        'prenom' => $first, 'nom' => (string) $c['name'], 'email' => (string) ($c['email'] ?? ''),
        'zone' => (string) ($c['zone'] ?? ''), 'etape' => $stageName,
        'date' => (new DateTime('now', new DateTimeZone('Europe/Brussels')))->format('d/m/Y'),
        'portail' => crm_portal_url(),
    ];
    // Questionnaire relié à l'étape : même bouton connecté que l'e-mail d'étape
    // (deeplink #form=<id>&u=&k=, accès portail réémis), sauf si la case
    // « bouton questionnaire » de l'étape est décochée. {formulaire} disponible
    // dans le modèle ; sinon le bouton est ajouté en pied d'e-mail.
    $vars['formulaire'] = '';
    try {
        $st = db()->prepare("SELECT config FROM crm_stage_modules WHERE stage_idx = ? AND module_key = 'questionnaire' LIMIT 1");
        $st->execute([$sidx]);
        $mod = json_decode((string) ($st->fetchColumn() ?: ''), true);
        $formId = (int) (is_array($mod) ? ($mod['formId'] ?? 0) : 0);
        $fb = db()->prepare('SELECT form_button FROM crm_stages WHERE position = ? LIMIT 1');
        $fb->execute([$sidx]);
        $fbv = $fb->fetchColumn();
        if ($formId > 0 && ($fbv === null || $fbv === false || (int) $fbv !== 0) && !empty($c['email'])) {
            $vars['formulaire'] = form_mail_link($formId, (string) $c['email'], (string) ($c['name'] ?? ''));
        }
    } catch (Throwable $e) { /* module ou colonne absents : pas de bouton */ }
    $subject = followup_apply_vars((string) $cfg['subject'], $vars);
    $body = followup_apply_vars((string) $cfg['body'], $vars);
    if ($vars['formulaire'] !== '' && strpos((string) $cfg['body'], '{formulaire}') === false) {
        $body .= "\n\n👉 Remplir le questionnaire de l'étape : " . $vars['formulaire'];
    }
    // Rien d'ajouté d'office : le lien vers l'espace candidat n'entre dans le
    // message que si le modèle l'y place ({portail}), comme côté CRM.
    $err = null;
    $annexes = followup_attachments($cfg, $c);
    $sent = smtp_configured() && smtp_send((string) $c['email'], $subject, $body, $err, $annexes, mail_html_for($body));
    $tags = 'Relance,' . mb_substr($stageName, 0, 38) . ($annexes ? ',Pièce jointe' : '');
    try {
        db()->prepare('INSERT INTO crm_messages (prospect, direction, channel, to_addr, subject, body, status, error, tags, created_by) VALUES (?,?,?,?,?,?,?,?,?,?)')
            ->execute([(string) $c['name'], 'sortant', 'email', (string) $c['email'], $subject, $body, $sent ? 'envoye' : 'echec', $err, $tags, 'Automatisation']);
    } catch (Throwable $e) { /* journal best-effort */ }
    if (!empty($cfg['notifyConsultant'])) {
        $rec = setting('recruiter_email');
        if ($rec) { $e2 = null; smtp_send($rec, "[CRM] Relance $no/{$cfg['max']} — {$c['name']} ($stageName)", "Relance automatique envoyée à {$c['name']} ({$c['email']}) à l'étape « $stageName ».", $e2, [], null); }
    }
    audit_log('candidate_reminded', 'candidate', (string) $c['name'], ['stage_idx' => $sidx, 'stage' => $stageName, 'no' => $no, 'sent' => $sent, 'attachments' => count($annexes)]);
    return true;
}

/** Archive automatiquement un candidat inactif (traçable et réversible). */
function followup_archive(array $c, int $sidx, string $stageName, array $cfg, DateTime $entered): bool
{
    try {
        db()->prepare("INSERT INTO crm_followup_logs (candidate, stage_idx, stage_label, event, reminder_no, trigger_by, entered_at, payload) VALUES (?,?,?,'archivage',0,?,?,?)")
            ->execute([(string) $c['name'], $sidx, $stageName, 'auto', $entered->format('Y-m-d H:i:s'),
                json_encode(['reason' => $cfg['archiveReason']], JSON_UNESCAPED_UNICODE)]);
    } catch (Throwable $e) { return false; }   // déjà archivé pour ce cycle
    try {
        db()->prepare('UPDATE crm_candidates SET closed = 1, closure_reason = ?, closure_note = ?, closed_date = ?, closed_stage_idx = ?, closed_by = ?, auto_archived = 1 WHERE id = ?')
            ->execute([mb_substr((string) $cfg['archiveReason'], 0, 120), 'Archivage automatique (inactivité).',
                (new DateTime('now', new DateTimeZone('Europe/Brussels')))->format('d/m/Y'), $sidx, 'Automatisation', (int) $c['id']]);
    } catch (Throwable $e) { return false; }
    audit_log('candidate_auto_archived', 'candidate', (string) $c['name'], ['stage_idx' => $sidx, 'stage' => $stageName, 'reason' => $cfg['archiveReason']]);
    return true;
}

/* ==========================================================================
 * Implantations — back-office par point de vente (tables crm_loc_*).
 * DOSSIER : crm_loc (la fiche) + crm_loc_fournisseurs. Pas de surcharge
 *           locale : toutes les implantations suivent le référentiel réseau.
 * RÉSEAU  : crm_loc_ref (1 ligne de défauts), crm_loc_ref_postes,
 *           crm_loc_ref_lignes, crm_loc_ref_prix_m2, crm_loc_ref_fournisseurs.
 * Spécification : livraison-implantations.zip (documentation §2 à §11).
 * ========================================================================== */

function crm_loc_uuid(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
}

/** Clés du référentiel réseau (défauts financiers et de coûts — crm_loc_ref_*). */
function crm_loc_ref_keys(): array
{
    return ['food_cost_pct', 'emballage_pct', 'energie_pct', 'royalties_pct', 'marketing_pct',
        'maintenance_pct', 'assurances_pct', 'autres_pct', 'personnel_pct',
        'credit_taux', 'credit_duree_mois', 'leasing_taux', 'leasing_duree_mois',
        'apport_credit_pct', 'apport_leasing_pct', 'pret_marque_pct', 'pret_marque_taux',
        'pret_marque_duree_mois', 'ligne_credit_pct', 'provision_pct', 'plafond_endettement'];
}

/** Colonnes saisissables de la fiche (les champs calculés n'y figurent PAS). */
function crm_loc_v_cols(): array
{
    return ['code', 'nom', 'statut', 'candidat_id', 'responsable',
        'adresse', 'code_postal', 'ville', 'pays', 'latitude', 'longitude', 'zone_type',
        'zone_habitants', 'flux_pietons', 'parking', 'concurrents_500m',
        'surface_totale_m2', 'surface_vente_m2', 'surface_reserve_m2', 'terrasse_m2',
        'module_cafe', 'module_producteur', 'etat_local', 'hauteur_plafond_m', 'vitrine_ml',
        'puissance_elec_kva', 'evacuation_ok', 'extraction_ok',
        'loyer_mensuel', 'charges_mensuelles', 'garantie_locative', 'bail_type', 'bail_debut',
        'bail_duree_mois', 'indexation_pct', 'droit_au_bail', 'pas_de_porte',
        'benchmark_source', 'benchmark_ref', 'ca_m2_vente', 'ticket_moyen', 'clients_jour',
        'jours_ouverture_an', 'ca_annuel_plan', 'ca_rampe_mois', 'saisonnalite',
        'apport_candidat',
        'date_ouverture_cible', 'date_signature_bail', 'date_debut_travaux',
        'date_debut_formation', 'formation_option', 'date_ouverture_reelle'];
}

/** Champs écrits UNIQUEMENT par la publication du simulateur (étape 3). */
function crm_loc_sim_cols(): array
{
    return ['investissement_total', 'apport_exige', 'pret_marque', 'credit_montant',
        'leasing_montant', 'charge_mensuelle', 'taux_endettement', 'scenario_publie_at'];
}

function ensure_crm_loc_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    $num = 'DECIMAL(12,2) NULL'; $pct = 'DECIMAL(5,2) NULL';
    $vCols = [
        "crm_loc_code VARCHAR(60) NOT NULL DEFAULT ''", "crm_loc_nom VARCHAR(160) NOT NULL DEFAULT ''",
        "crm_loc_statut VARCHAR(40) NOT NULL DEFAULT 'prospect'", 'crm_loc_candidat_id VARCHAR(160) NULL',
        'crm_loc_responsable VARCHAR(160) NULL', 'crm_loc_opp_id INT NULL',
        "crm_loc_adresse VARCHAR(190) NULL", 'crm_loc_code_postal VARCHAR(12) NULL',
        'crm_loc_ville VARCHAR(120) NULL', "crm_loc_pays VARCHAR(4) NOT NULL DEFAULT 'BE'",
        "crm_loc_latitude DECIMAL(9,5) NULL", 'crm_loc_longitude DECIMAL(9,5) NULL',
        'crm_loc_zone_type VARCHAR(40) NULL', 'crm_loc_zone_habitants INT NULL',
        'crm_loc_flux_pietons INT NULL', 'crm_loc_parking TINYINT(1) NOT NULL DEFAULT 0',
        'crm_loc_concurrents_500m INT NULL',
        "crm_loc_surface_totale_m2 $num", "crm_loc_surface_vente_m2 $num", "crm_loc_surface_reserve_m2 $num",
        "crm_loc_terrasse_m2 $num", 'crm_loc_module_cafe TINYINT(1) NOT NULL DEFAULT 0',
        'crm_loc_module_producteur TINYINT(1) NOT NULL DEFAULT 0', 'crm_loc_etat_local VARCHAR(20) NULL',
        "crm_loc_hauteur_plafond_m $num", "crm_loc_vitrine_ml $num", "crm_loc_puissance_elec_kva $num",
        'crm_loc_evacuation_ok TINYINT(1) NOT NULL DEFAULT 0', 'crm_loc_extraction_ok TINYINT(1) NOT NULL DEFAULT 0',
        "crm_loc_loyer_mensuel $num", "crm_loc_charges_mensuelles $num", "crm_loc_garantie_locative $num",
        'crm_loc_bail_type VARCHAR(40) NULL', 'crm_loc_bail_debut DATE NULL', 'crm_loc_bail_duree_mois INT NULL',
        "crm_loc_indexation_pct $pct", "crm_loc_droit_au_bail $num", "crm_loc_pas_de_porte $num",
        "crm_loc_benchmark_source VARCHAR(40) NOT NULL DEFAULT 'reseau_moyen'", 'crm_loc_benchmark_ref VARCHAR(60) NULL',
        "crm_loc_ca_m2_vente $num", "crm_loc_ticket_moyen $num", 'crm_loc_clients_jour INT NULL',
        'crm_loc_jours_ouverture_an INT NULL', "crm_loc_ca_annuel_plan $num", 'crm_loc_ca_rampe_mois INT NULL',
        'crm_loc_saisonnalite TEXT NULL', "crm_loc_apport_candidat $num",
        'crm_loc_date_ouverture_cible DATE NULL', 'crm_loc_date_signature_bail DATE NULL',
        'crm_loc_date_debut_travaux DATE NULL', 'crm_loc_date_debut_formation DATE NULL',
        'crm_loc_formation_option VARCHAR(40) NULL', 'crm_loc_date_ouverture_reelle DATE NULL',
    ];
    foreach (crm_loc_sim_cols() as $c) $vCols[] = $c === 'scenario_publie_at' ? 'crm_loc_scenario_publie_at DATETIME NULL' : "crm_loc_$c DECIMAL(14,2) NULL";
    db()->exec('CREATE TABLE IF NOT EXISTS crm_loc (
        crm_loc_id CHAR(36) PRIMARY KEY, ' . implode(', ', $vCols) . ',
        crm_loc_updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        crm_loc_updated_by VARCHAR(160) NULL,
        UNIQUE KEY uq_crm_loc_code (crm_loc_code)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    db()->exec('CREATE TABLE IF NOT EXISTS crm_loc_fournisseurs (
        crm_loc_fou_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        crm_loc_fou_loc_id CHAR(36) NOT NULL, crm_loc_fou_corps VARCHAR(60) NOT NULL,
        crm_loc_fou_entreprise VARCHAR(160) NULL, crm_loc_fou_contact VARCHAR(160) NULL,
        crm_loc_fou_tel VARCHAR(60) NULL, crm_loc_fou_email VARCHAR(190) NULL,
        crm_loc_fou_devis_recu TINYINT(1) NOT NULL DEFAULT 0, crm_loc_fou_notes TEXT NULL,
        UNIQUE KEY uq_fou (crm_loc_fou_loc_id, crm_loc_fou_corps)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    $refCols = [];
    foreach (crm_loc_ref_keys() as $c) $refCols[] = "crm_loc_ref_$c DECIMAL(12,2) NOT NULL DEFAULT 0";
    db()->exec('CREATE TABLE IF NOT EXISTS crm_loc_ref (
        crm_loc_ref_id TINYINT PRIMARY KEY, ' . implode(', ', $refCols) . ",
        crm_loc_ref_formation_option VARCHAR(40) NOT NULL DEFAULT 'A_parcours_paye',
        crm_loc_ref_formation_cout DECIMAL(12,2) NOT NULL DEFAULT 30000,
        crm_loc_ref_formation_dette_pct DECIMAL(5,2) NOT NULL DEFAULT 100,
        crm_loc_ref_updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        crm_loc_ref_updated_by VARCHAR(160) NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    db()->exec('CREATE TABLE IF NOT EXISTS crm_loc_ref_postes (
        crm_loc_refp_code VARCHAR(60) PRIMARY KEY, crm_loc_refp_libelle VARCHAR(160) NOT NULL,
        crm_loc_refp_description VARCHAR(255) NULL, crm_loc_refp_financement VARCHAR(20) NOT NULL,
        crm_loc_refp_apport_pct DECIMAL(5,2) NOT NULL DEFAULT 20,
        crm_loc_refp_confrontable TINYINT(1) NOT NULL DEFAULT 1,
        crm_loc_refp_module VARCHAR(20) NULL, crm_loc_refp_brut DECIMAL(12,2) NOT NULL DEFAULT 0,
        crm_loc_refp_echelle DECIMAL(6,3) NOT NULL DEFAULT 1,
        crm_loc_refp_position SMALLINT NOT NULL DEFAULT 0
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    db()->exec('CREATE TABLE IF NOT EXISTS crm_loc_ref_lignes (
        crm_loc_refl_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        crm_loc_refl_poste VARCHAR(60) NOT NULL, crm_loc_refl_produit VARCHAR(190) NOT NULL,
        crm_loc_refl_modele VARCHAR(160) NULL,
        crm_loc_refl_fournisseur VARCHAR(60) NULL,
        crm_loc_refl_qty DECIMAL(10,2) NOT NULL DEFAULT 1,
        crm_loc_refl_prix_net DECIMAL(12,2) NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    // Table déjà en place ? On ajoute qty (défaut 1) et modèle sans rien casser.
    try { if (!db()->query("SHOW COLUMNS FROM crm_loc_ref_lignes LIKE 'crm_loc_refl_qty'")->fetch()) db()->exec("ALTER TABLE crm_loc_ref_lignes ADD COLUMN crm_loc_refl_modele VARCHAR(160) NULL AFTER crm_loc_refl_produit, ADD COLUMN crm_loc_refl_qty DECIMAL(10,2) NOT NULL DEFAULT 1 AFTER crm_loc_refl_fournisseur"); } catch (Throwable $e) {}
    db()->exec('CREATE TABLE IF NOT EXISTS crm_loc_ref_prix_m2 (
        crm_loc_refm_ouvrage VARCHAR(60) PRIMARY KEY, crm_loc_refm_libelle VARCHAR(160) NOT NULL,
        crm_loc_refm_prix_min DECIMAL(12,2) NOT NULL, crm_loc_refm_prix_net DECIMAL(12,2) NOT NULL,
        crm_loc_refm_surface VARCHAR(20) NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    db()->exec('CREATE TABLE IF NOT EXISTS crm_loc_ref_fournisseurs (
        crm_loc_reff_corps VARCHAR(60) PRIMARY KEY, crm_loc_reff_libelle VARCHAR(160) NOT NULL,
        crm_loc_reff_entreprise VARCHAR(160) NULL, crm_loc_reff_reference VARCHAR(190) NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    /* Surcharges PAR PROJET (décision client, sept. 2026) : le référentiel
     * reste la base, mais un devis ou une facture peut le remplacer poste par
     * poste, et une ligne d'exploitation peut être fixée en € ou en %. Le
     * référentiel réseau lui-même n'est jamais modifié par un projet. */
    db()->exec('CREATE TABLE IF NOT EXISTS crm_loc_overrides (
        crm_loc_ovr_loc_id CHAR(36) NOT NULL, crm_loc_ovr_key VARCHAR(80) NOT NULL,
        crm_loc_ovr_valeur DECIMAL(14,2) NOT NULL, crm_loc_ovr_unit VARCHAR(4) NOT NULL DEFAULT \'eur\',
        crm_loc_ovr_source VARCHAR(12) NOT NULL DEFAULT \'devis\', crm_loc_ovr_note VARCHAR(190) NULL,
        crm_loc_ovr_updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        PRIMARY KEY (crm_loc_ovr_loc_id, crm_loc_ovr_key)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    /* Le devis lui-même : son numéro et son fournisseur (ajoutés après coup). */
    foreach (['crm_loc_ovr_devis_no' => 'VARCHAR(80) NULL', 'crm_loc_ovr_fournisseur' => 'VARCHAR(160) NULL'] as $col => $def) {
        try { $has = db()->query("SHOW COLUMNS FROM crm_loc_overrides LIKE '$col'")->fetch(); if (!$has) db()->exec("ALTER TABLE crm_loc_overrides ADD COLUMN $col $def"); } catch (Throwable $e) {}
    }
    /* Pièces jointes du dossier (devis PDF, factures…), rattachées à une clé
     * (« poste:gros_oeuvre ») ou générales. Indépendantes des surcharges : un
     * PDF se joint avant que le montant soit saisi, et survit à son retrait —
     * c'est une pièce du dossier, pas un attribut d'un chiffre. */
    db()->exec('CREATE TABLE IF NOT EXISTS crm_loc_files (
        crm_loc_file_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        crm_loc_file_loc_id CHAR(36) NOT NULL, crm_loc_file_key VARCHAR(80) NOT NULL DEFAULT \'\',
        crm_loc_file_name VARCHAR(190) NOT NULL, crm_loc_file_path VARCHAR(255) NOT NULL,
        crm_loc_file_size INT UNSIGNED NOT NULL DEFAULT 0,
        crm_loc_file_created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_locfile_loc (crm_loc_file_loc_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    /* colonne de liaison ajoutée après coup si la table existait déjà */
    try { $has = db()->query("SHOW COLUMNS FROM crm_loc LIKE 'crm_loc_opp_id'")->fetch(); if (!$has) db()->exec('ALTER TABLE crm_loc ADD COLUMN crm_loc_opp_id INT NULL'); } catch (Throwable $e) {}
    crm_loc_seed_ref();
    crm_loc_ref_renames_2026_10();
}

/**
 * Reprise UNE fois pour toutes des quatre annotations client d'octobre 2026
 * sur le référentiel DÉJÀ EN BASE (les défauts ci-dessus ne servent qu'à une
 * base vide) :
 *  · poste « Droits de marque » → « Droits de marque, d'entrée » ;
 *  · P&L : « Royalties franchise » + « Redevance assistance » → UNE ligne
 *    « Royalties franchise & assistance », % additionnés (2 + 1,5 = 3,5),
 *    sur la clé `royalties_pct` (les réels `exploit:royalties_pct` suivent ;
 *    un réel posé sur `assistance_pct` est reporté sur la ligne fusionnée
 *    s'il n'y en a pas déjà un, sinon il est retiré — dit dans le journal) ;
 *  · « Marketing national / local » → « Marketing national » ;
 *  · sous-total « Disponible pour rémunération » → « Disponible pour le gérant ».
 * Idempotent (`impl_ref_renames_2026_10`) : on ne repasse jamais derrière une
 * correction faite ensuite par le client dans le Référentiel.
 */
function crm_loc_ref_renames_2026_10(): void
{
    try {
        if (setting('impl_ref_renames_2026_10') === '1') return;
        db()->prepare("UPDATE crm_loc_ref_postes SET crm_loc_refp_libelle = ? WHERE crm_loc_refp_code = 'droits' AND crm_loc_refp_libelle = 'Droits de marque'")
            ->execute(["Droits de marque, d'entrée"]);
        $raw = setting('impl_pnl');
        $pnl = $raw ? json_decode($raw, true) : null;
        if (is_array($pnl) && is_array($pnl['items'] ?? null)) {
            $lib = static fn($x): string => mb_strtolower(trim((string) $x));
            foreach ($pnl['items'] as &$it) {
                if (!is_array($it)) continue;
                if (($it['kind'] ?? '') === 'soustotal') {
                    if ($lib($it['libelle'] ?? '') === 'disponible pour rémunération') $it['libelle'] = 'Disponible pour le gérant';
                    continue;
                }
                if (($it['kind'] ?? '') !== 'rubrique' || !is_array($it['postes'] ?? null)) continue;
                $iRoy = null; $iAss = null;
                foreach ($it['postes'] as $i => $po) {
                    if (!is_array($po)) continue;
                    $k = (string) ($po['key'] ?? ''); $l = $lib($po['libelle'] ?? '');
                    if ($k === 'royalties_pct' || $l === 'royalties franchise') $iRoy = $i;
                    elseif ($k === 'assistance_pct' || $l === 'redevance assistance') $iAss = $i;
                    elseif ($l === 'marketing national / local') $it['postes'][$i]['libelle'] = 'Marketing national';
                }
                if ($iRoy !== null && $iAss !== null) {
                    $roy = &$it['postes'][$iRoy]; $ass = $it['postes'][$iAss];
                    $roy['libelle'] = 'Royalties franchise & assistance';
                    $roy['pct'] = round((float) ($roy['pct'] ?? 0) + (float) ($ass['pct'] ?? 0), 2);
                    if (trim((string) ($roy['description'] ?? '')) === '' || $lib($roy['description'] ?? '') === 'redevance marque') $roy['description'] = 'Redevance marque et accompagnement franchisé';
                    unset($roy);
                    $kRoy = (string) ($it['postes'][$iRoy]['key'] ?? 'royalties_pct'); $kAss = (string) ($ass['key'] ?? 'assistance_pct');
                    array_splice($it['postes'], $iAss, 1);
                    // Les réels posés sur l'ancienne ligne « assistance » : reportés
                    // sur la ligne fusionnée quand elle n'en a pas, sinon retirés.
                    try {
                        $rows = db()->prepare('SELECT crm_loc_ovr_loc_id AS loc FROM crm_loc_overrides WHERE crm_loc_ovr_key = ?');
                        $rows->execute(["exploit:$kAss"]);
                        foreach ($rows->fetchAll() as $r) {
                            $has = db()->prepare('SELECT COUNT(*) FROM crm_loc_overrides WHERE crm_loc_ovr_loc_id = ? AND crm_loc_ovr_key = ?');
                            $has->execute([$r['loc'], "exploit:$kRoy"]);
                            if (!(int) $has->fetchColumn()) {
                                db()->prepare('UPDATE crm_loc_overrides SET crm_loc_ovr_key = ? WHERE crm_loc_ovr_loc_id = ? AND crm_loc_ovr_key = ?')->execute(["exploit:$kRoy", $r['loc'], "exploit:$kAss"]);
                            } else {
                                db()->prepare('DELETE FROM crm_loc_overrides WHERE crm_loc_ovr_loc_id = ? AND crm_loc_ovr_key = ?')->execute([$r['loc'], "exploit:$kAss"]);
                                error_log("impl_ref_renames_2026_10: réel exploit:$kAss retiré sur l'implantation {$r['loc']} (la ligne fusionnée en portait déjà un)");
                            }
                        }
                    } catch (Throwable $e) { /* table absente : rien à reporter */ }
                }
            }
            unset($it);
            setting_put('impl_pnl', json_encode($pnl, JSON_UNESCAPED_UNICODE));
        }
        setting_put('impl_ref_renames_2026_10', '1');
    } catch (Throwable $e) { /* on retentera au passage suivant */ }
}

/** Les pièces jointes d'un dossier, dans l'ordre d'ajout. */
function crm_loc_files(string $locId): array
{
    $out = [];
    try {
        $st = db()->prepare('SELECT * FROM crm_loc_files WHERE crm_loc_file_loc_id = ? ORDER BY crm_loc_file_id');
        $st->execute([$locId]);
        foreach ($st->fetchAll() as $r) {
            $out[] = ['id' => (int) $r['crm_loc_file_id'], 'key' => (string) $r['crm_loc_file_key'], 'name' => (string) $r['crm_loc_file_name'],
                      'url' => (string) $r['crm_loc_file_path'], 'size' => (int) $r['crm_loc_file_size'], 'createdAt' => (string) $r['crm_loc_file_created_at']];
        }
    } catch (Throwable $e) { /* table absente : aucune pièce */ }
    return $out;
}

/** Les surcharges d'un dossier, indexées par clé (« poste:<code> », « exploit:<k> »). */
function crm_loc_overrides(string $locId): array
{
    $out = [];
    try {
        $st = db()->prepare('SELECT * FROM crm_loc_overrides WHERE crm_loc_ovr_loc_id = ?');
        $st->execute([$locId]);
        foreach ($st->fetchAll() as $r) {
            $out[(string) $r['crm_loc_ovr_key']] = [
                'valeur' => (float) $r['crm_loc_ovr_valeur'], 'unit' => (string) $r['crm_loc_ovr_unit'],
                'source' => (string) $r['crm_loc_ovr_source'], 'note' => (string) ($r['crm_loc_ovr_note'] ?? ''),
                'devisNo' => (string) ($r['crm_loc_ovr_devis_no'] ?? ''), 'fournisseur' => (string) ($r['crm_loc_ovr_fournisseur'] ?? ''),
            ];
        }
    } catch (Throwable $e) { /* table absente : aucune surcharge */ }
    return $out;
}

/** Défauts réseau + catalogues, semés une seule fois (modifiables ensuite en base / ⚙️). */
function crm_loc_seed_ref(): void
{
    if (!(int) db()->query('SELECT COUNT(*) FROM crm_loc_ref')->fetchColumn()) {
        $d = ['food_cost_pct' => 37, 'emballage_pct' => 3, 'energie_pct' => 5, 'royalties_pct' => 5,
            'marketing_pct' => 2, 'maintenance_pct' => 2, 'assurances_pct' => 1.5, 'autres_pct' => 2,
            'personnel_pct' => 25, 'credit_taux' => 4.9, 'credit_duree_mois' => 84, 'leasing_taux' => 5.2,
            'leasing_duree_mois' => 60, 'apport_credit_pct' => 20, 'apport_leasing_pct' => 20,
            'pret_marque_pct' => 20, 'pret_marque_taux' => 7, 'pret_marque_duree_mois' => 84,
            'ligne_credit_pct' => 5, 'provision_pct' => 8, 'plafond_endettement' => 8];
        $cols = ['crm_loc_ref_id']; $vals = [1];
        foreach ($d as $k => $v) { $cols[] = "crm_loc_ref_$k"; $vals[] = $v; }
        db()->prepare('INSERT INTO crm_loc_ref (' . implode(',', $cols) . ') VALUES (' . rtrim(str_repeat('?,', count($vals)), ',') . ')')->execute($vals);
    }
    if (!(int) db()->query('SELECT COUNT(*) FROM crm_loc_ref_postes')->fetchColumn()) {
        $postes = [
            ['honoraires', 'Honoraires & études', 'Engagés avant travaux', 'credit', 1, null, 24800, 0.86],
            ['gros_oeuvre', 'Gros œuvre & second œuvre', 'Entreprise générale — facture de chantier', 'credit', 1, null, 133500, 0.57],
            ['electricite', 'Électricité & éclairage', 'Électricien agréé — facture et certificat', 'credit', 1, null, 29000, 0.76],
            ['froid', 'Froid & conservation', 'Frigoriste — fourniture et pose', 'leasing', 1, null, 80200, 0.63],
            ['production', 'Matériel de production', 'Bruyerre — pro forma puis facture', 'leasing', 1, null, 102112, 0.55],
            ['agencement', 'Agencement & POS', 'Agenceur et fournisseur POS', 'credit', 1, null, 26900, 0.87],
            ['enseigne', 'Enseigne & signalétique', 'Enseigniste — facture de pose', 'credit', 1, null, 28000, 0.94],
            ['droits', "Droits de marque, d'entrée", 'Contractuel — pas de mise en concurrence', 'credit', 0, null, 69000, 1],
            ['formation', 'Formation', 'Payée puis remboursée par le crédit d’investissement', 'credit', 0, null, 30000, 1],
            ['petit_materiel', 'Petit matériel & consommables', 'Achats fractionnés — non rattachables', 'credit', 0, null, 9650, 0.89],
            ['module_cafe', 'Module AtelierCafé', 'Module optionnel — actif si retenu au compteur', 'credit', 1, 'cafe', 86500, 1],
            ['module_producteur', 'Module Producteur Franchisé', 'Module optionnel — actif si retenu au compteur', 'leasing', 1, 'producteur', 130404, 1],
            ['provision', 'Provision pour imprévus', 'Provision calculée — jamais facturée telle quelle', 'credit', 0, null, 0, 1],
        ];
        $st = db()->prepare('INSERT INTO crm_loc_ref_postes (crm_loc_refp_code,crm_loc_refp_libelle,crm_loc_refp_description,crm_loc_refp_financement,crm_loc_refp_confrontable,crm_loc_refp_module,crm_loc_refp_brut,crm_loc_refp_echelle,crm_loc_refp_position) VALUES (?,?,?,?,?,?,?,?,?)');
        foreach ($postes as $i => $p) $st->execute([...$p, $i]);
    }
    if (!(int) db()->query('SELECT COUNT(*) FROM crm_loc_ref_lignes')->fetchColumn()) {
        // Catalogue de départ : les lignes de chaque poste (somme = brut du poste).
        // Base de l'investissement — à affiner ligne par ligne dans l'onglet Catalogue.
        $lignes = [
            ['honoraires', 'Architecte & permis', 'bureau_etudes', 9800],
            ['honoraires', 'Bureau d’études techniques', 'bureau_etudes', 7500],
            ['honoraires', 'Coordination sécurité', 'bureau_etudes', 3500],
            ['honoraires', 'Études de sol & mesurage', 'bureau_etudes', 4000],
            ['gros_oeuvre', 'Démolition & évacuation', 'entreprise_generale', 12500],
            ['gros_oeuvre', 'Maçonnerie & percements', 'entreprise_generale', 22000],
            ['gros_oeuvre', 'Chape & sols', 'entreprise_generale', 18500],
            ['gros_oeuvre', 'Cloisons & faux plafonds', 'entreprise_generale', 16500],
            ['gros_oeuvre', 'Carrelage & faïence', 'entreprise_generale', 14000],
            ['gros_oeuvre', 'Plomberie & sanitaire', 'entreprise_generale', 12000],
            ['gros_oeuvre', 'HVAC & extraction', 'hvac', 24000],
            ['gros_oeuvre', 'Peinture & finitions', 'peintre', 14000],
            ['electricite', 'Tableau & alimentation 60 kVA', 'electricien', 8500],
            ['electricite', 'Câblage & prises', 'electricien', 9000],
            ['electricite', 'Éclairage boutique', 'electricien', 7500],
            ['electricite', 'Courants faibles & réseau', 'electricien', 4000],
            ['froid', 'Chambre froide positive', 'frigoriste', 18500],
            ['froid', 'Chambre froide négative', 'frigoriste', 21500],
            ['froid', 'Vitrines réfrigérées', 'frigoriste', 26200],
            ['froid', 'Cellule de refroidissement', 'frigoriste', 14000],
            ['production', 'Four à soles', 'production', 38500],
            ['production', 'Pétrin & batteur', 'production', 17612],
            ['production', 'Armoires de pousse', 'production', 15500],
            ['production', 'Laminoir', 'production', 9800],
            ['production', 'Tables inox & bacs', 'production', 12200],
            ['production', 'Petit équipement labo', 'production', 8500],
            ['agencement', 'Comptoir & caisse', 'agenceur', 12400],
            ['agencement', 'Mobilier & présentation', 'agenceur', 9000],
            ['agencement', 'Système de caisse & POS', 'agenceur', 5500],
            ['enseigne', 'Enseigne de façade', 'enseigniste', 15500],
            ['enseigne', 'Signalétique intérieure', 'enseigniste', 6000],
            ['enseigne', 'Habillage de vitrine', 'enseigniste', 6500],
            ['droits', 'Droit d’entrée', null, 20000],
            ['droits', 'Licence de marque & savoir-faire', null, 29000],
            ['droits', 'Assistance à l’ouverture', null, 20000],
            ['formation', 'Parcours de formation (option A)', null, 30000],
            ['petit_materiel', 'Petit matériel de vente', 'petit_materiel', 3650],
            ['petit_materiel', 'Consommables d’ouverture', 'petit_materiel', 3000],
            ['petit_materiel', 'Tenues & EPI', 'petit_materiel', 3000],
            ['module_cafe', 'Aménagement de la salle', 'entreprise_generale', 32000],
            ['module_cafe', 'Machine espresso & moulins', 'production', 18500],
            ['module_cafe', 'Mobilier café', 'agenceur', 21000],
            ['module_cafe', 'Vaisselle & petit équipement', 'petit_materiel', 15000],
            ['module_producteur', 'Four supplémentaire', 'production', 42000],
            ['module_producteur', 'Ligne de production complète', 'production', 55404],
            ['module_producteur', 'Armoires de pousse supplémentaires', 'production', 18000],
            ['module_producteur', 'Aménagement labo étendu', 'entreprise_generale', 15000],
        ];
        $st = db()->prepare('INSERT INTO crm_loc_ref_lignes (crm_loc_refl_poste, crm_loc_refl_produit, crm_loc_refl_fournisseur, crm_loc_refl_prix_net) VALUES (?,?,?,?)');
        foreach ($lignes as $l) $st->execute($l);
    }
    if (!(int) db()->query('SELECT COUNT(*) FROM crm_loc_ref_prix_m2')->fetchColumn()) {
        $rows = [
            ['gros_oeuvre', 'Gros œuvre', 420, 560, 'totale'], ['chape_sols', 'Chape & sols', 55, 78, 'totale'],
            ['carrelage', 'Carrelage', 60, 85, 'vente'], ['cloisons', 'Cloisons & plafonds', 48, 65, 'murs'],
            ['peinture', 'Peinture & finitions', 22, 32, 'murs'], ['elec_forts', 'Électricité courants forts', 95, 120, 'totale'],
            ['elec_faibles', 'Courants faibles & réseau', 28, 38, 'totale'], ['plomberie', 'Plomberie & sanitaire', 40, 55, 'labo_reserve'],
            ['hvac', 'HVAC & extraction', 110, 140, 'labo_reserve'], ['menuiseries_int', 'Menuiseries intérieures', 35, 48, 'murs'],
            ['vitrine', 'Vitrine & menuiseries ext.', 380, 450, 'vente'], ['cafe_amenagement', 'Aménagement salle café', 260, 320, 'cafe'],
        ];
        $st = db()->prepare('INSERT INTO crm_loc_ref_prix_m2 VALUES (?,?,?,?,?)');
        foreach ($rows as $r) $st->execute($r);
    }
    if (!(int) db()->query('SELECT COUNT(*) FROM crm_loc_ref_fournisseurs')->fetchColumn()) {
        $rows = [
            ['bureau_etudes', 'Bureau d’études / architecte', null, null],
            ['entreprise_generale', 'Entreprise générale', null, null],
            ['electricien', 'Électricien agréé', null, null],
            ['frigoriste', 'Frigoriste', null, null],
            ['production', 'Matériel de production', 'Bruyerre', 'Pro forma réseau'],
            ['agenceur', 'Agenceur & fournisseur POS', null, null],
            ['enseigniste', 'Enseigniste', null, null],
            ['hvac', 'HVAC & extraction', null, null],
            ['peintre', 'Peinture & finitions', null, null],
            ['petit_materiel', 'Petit matériel & consommables', null, null],
        ];
        $st = db()->prepare('INSERT INTO crm_loc_ref_fournisseurs VALUES (?,?,?,?)');
        foreach ($rows as $r) $st->execute($r);
    }
}

/** Crée une fiche crm_loc pour chaque emplacement actif qui n'en a pas encore. */
function crm_loc_seed_from_opportunities(): void
{
    try {
        $opps = db()->query('SELECT id, city, spot, surface, postal_code FROM cd_opportunities WHERE archived = 0')->fetchAll();
    } catch (Throwable $e) { return; }
    if (!$opps) return;
    $known = db()->query('SELECT crm_loc_opp_id FROM crm_loc WHERE crm_loc_opp_id IS NOT NULL')->fetchAll(PDO::FETCH_COLUMN);
    $known = array_map('intval', $known);
    $ins = db()->prepare('INSERT INTO crm_loc (crm_loc_id, crm_loc_code, crm_loc_nom, crm_loc_ville, crm_loc_adresse, crm_loc_code_postal, crm_loc_surface_totale_m2, crm_loc_opp_id, crm_loc_updated_by)
        VALUES (?,?,?,?,?,?,?,?,?)');
    foreach ($opps as $o) {
        if (in_array((int) $o['id'], $known, true)) continue;
        $ville = trim((string) ($o['city'] ?? ''));
        $prefix = strtoupper(preg_replace('/[^A-Za-z]/', '', iconv('UTF-8', 'ASCII//TRANSLIT', $ville) ?: 'LOC'));
        $code = 'LAB-' . substr($prefix ?: 'LOC', 0, 3) . '-' . str_pad((string) $o['id'], 2, '0', STR_PAD_LEFT);
        $surface = null;
        if (preg_match('/(\d+)/', (string) ($o['surface'] ?? ''), $m)) $surface = (float) $m[1];
        try {
            $ins->execute([crm_loc_uuid(), $code, "L'Atelier By — " . ($ville ?: 'Implantation ' . $o['id']),
                $ville ?: null, trim((string) ($o['spot'] ?? '')) ?: null, trim((string) ($o['postal_code'] ?? '')) ?: null,
                $surface, (int) $o['id'], 'CRM (emplacement)']);
        } catch (Throwable $e) { /* code en doublon : on passe */ }
    }
}

function crm_loc_row_out(array $r): array
{
    $v = ['id' => $r['crm_loc_id'], 'updatedAt' => (string) ($r['crm_loc_updated_at'] ?? ''), 'updatedBy' => (string) ($r['crm_loc_updated_by'] ?? '')];
    foreach (crm_loc_v_cols() as $c) {
        $val = $r["crm_loc_$c"] ?? null;
        if (in_array($c, ['parking', 'module_cafe', 'module_producteur', 'evacuation_ok', 'extraction_ok'], true)) $val = (bool) $val;
        $v[$c] = $val;
    }
    $sim = [];
    foreach (crm_loc_sim_cols() as $c) $sim[$c] = $r["crm_loc_$c"] ?? null;
    return ['v' => $v, 'sim' => $sim];
}

/* ---------------------------------------------------------------------------
 * Compte de résultat réseau (P&L) — la STRUCTURE de l'exploitation : rubriques,
 * postes (% du CA, PCMN, gestion) et sous-totaux par formule. Réglée une fois
 * dans le Référentiel, héritée par chaque dossier, qui y pose ses réels par la
 * clé « exploit:<key> » (surcharges). Stockée en JSON dans crm_settings
 * (impl_pnl) : une structure se lit et s'enregistre d'un bloc.
 * Le défaut reprend le budget de référence du client (sept. 2026).
 * --------------------------------------------------------------------------- */
function crm_loc_pnl_default(): array
{
    $p = fn (string $k, string $lib, float $pct, string $desc = '', string $gest = '', string $pcmn = '', ?string $special = null) =>
        ['key' => $k, 'libelle' => $lib, 'description' => $desc, 'gestion' => $gest, 'pcmn' => $pcmn, 'pct' => $pct, 'special' => $special];
    return ['labels' => ['ebitda' => 'EBITDA', 'resultat' => 'Résultat avant impôt'], 'items' => [
        ['kind' => 'rubrique', 'key' => 'matieres', 'libelle' => 'Matière première & Emballage', 'postes' => [
            $p('food_cost_pct', 'Matière première', 36),
            $p('emballage_pct', 'Emballage', 2),
        ]],
        ['kind' => 'soustotal', 'key' => 'marge_brute', 'libelle' => 'Marge brute', 'a' => 'ca', 'b' => 'matieres'],
        ['kind' => 'rubrique', 'key' => 'occupation', 'libelle' => 'Occupation', 'postes' => [
            $p('loyer', 'Loyer + charges locatives', 7, 'Selon emplacement', 'Fixe', '', 'loyer'),
            $p('energie_pct', 'Énergie (eau, gaz, électricité)', 5, 'Variable selon la saison', "Groupement d'achat"),
            $p('maintenance_pct', 'Maintenance & nettoyage', 0.5, 'Entretien du matériel', 'Préventif et régulier'),
            $p('assurances_pct', 'Assurances, licences, etc.', 1, '', 'Suivi des échéances'),
        ]],
        // Royalties et assistance : UNE ligne à 3,5 % (annotation client, oct.
        // 2026) ; la clé historique `royalties_pct` est gardée pour les réels.
        ['kind' => 'rubrique', 'key' => 'redevances', 'libelle' => 'Redevances de marque', 'postes' => [
            $p('royalties_pct', 'Royalties franchise & assistance', 3.5, 'Redevance marque et accompagnement franchisé', 'Fixe'),
            $p('marketing_pct', 'Marketing national', 1.5, 'Communication', 'Fixe'),
        ]],
        ['kind' => 'rubrique', 'key' => 'investissement', 'libelle' => 'Investissement', 'postes' => [
            $p('amortissements_pct', 'Amortissements / leasing', 7, 'Machines, mobilier', 'Fixe'),
        ]],
        ['kind' => 'rubrique', 'key' => 'frais_generaux', 'libelle' => 'Frais généraux', 'postes' => [
            $p('autres_pct', 'Autres (comptabilité, banque…)', 1.5, '', 'Optimisation des prestataires'),
        ]],
    ]];
}

/** Nettoie une structure reçue du navigateur : clés sûres et uniques, nombres
 *  bornés, formules qui pointent sur des éléments existants. Retourne null si
 *  rien d'exploitable — on ne remplace jamais une structure par du vide. */
function crm_loc_pnl_clean($in): ?array
{
    if (!is_array($in) || !is_array($in['items'] ?? null)) return null;
    $key = fn ($v) => preg_replace('/[^a-z0-9_]/', '', strtolower(trim((string) $v)));
    $txt = fn ($v, int $n) => mb_substr(trim((string) $v), 0, $n);
    $items = []; $seen = []; $rubs = []; $subs = [];
    foreach ($in['items'] as $it) {
        if (!is_array($it)) continue;
        $k = $key($it['key'] ?? '');
        if ($k === '' || isset($seen[$k])) $k = $k === '' ? 'r' . (count($seen) + 1) : $k . '_' . (count($seen) + 1);
        $seen[$k] = true;
        if (($it['kind'] ?? '') === 'rubrique') {
            $postes = [];
            foreach ((array) ($it['postes'] ?? []) as $po) {
                if (!is_array($po)) continue;
                $pk = $key($po['key'] ?? '');
                if ($pk === '' || isset($seen[$pk])) $pk = ($pk === '' ? 'p' : $pk . '_') . (count($seen) + 1);
                $seen[$pk] = true;
                $postes[] = ['key' => $pk, 'libelle' => $txt($po['libelle'] ?? '', 120) ?: 'Poste', 'description' => $txt($po['description'] ?? '', 160),
                    'gestion' => $txt($po['gestion'] ?? '', 80), 'pcmn' => $txt($po['pcmn'] ?? '', 12),
                    'pct' => max(0, min(100, round((float) ($po['pct'] ?? 0), 2))), 'special' => ($po['special'] ?? null) === 'loyer' ? 'loyer' : null];
            }
            $rubs[] = $k;
            $items[] = ['kind' => 'rubrique', 'key' => $k, 'libelle' => $txt($it['libelle'] ?? '', 120) ?: 'Rubrique', 'postes' => $postes];
        } elseif (($it['kind'] ?? '') === 'soustotal') {
            $a = $key($it['a'] ?? 'ca'); $b = $key($it['b'] ?? 'all');
            // Une formule ne peut viser que ce qui la précède : CA ou un sous-total déjà défini, moins une rubrique déjà définie (ou toutes).
            if ($a !== 'ca' && !in_array($a, $subs, true)) $a = 'ca';
            if ($b !== 'all' && !in_array($b, $rubs, true)) $b = 'all';
            $subs[] = $k;
            $items[] = ['kind' => 'soustotal', 'key' => $k, 'libelle' => $txt($it['libelle'] ?? '', 120) ?: 'Sous-total', 'a' => $a, 'b' => $b];
        }
    }
    // Libellés des deux lignes finales (EBITDA, résultat) : texte libre, jamais vide.
    $labels = is_array($in['labels'] ?? null) ? $in['labels'] : [];
    $lab = ['ebitda' => $txt($labels['ebitda'] ?? '', 80) ?: 'EBITDA', 'resultat' => $txt($labels['resultat'] ?? '', 80) ?: 'Résultat avant impôt'];
    return $rubs ? ['items' => $items, 'labels' => $lab] : null;
}

function crm_loc_pnl(): array
{
    $raw = setting('impl_pnl');
    if ($raw !== null) { $d = crm_loc_pnl_clean(json_decode($raw, true)); if ($d) return $d; }
    return crm_loc_pnl_default();
}

function crm_loc_ref_out(): array
{
    $ref = db()->query('SELECT * FROM crm_loc_ref WHERE crm_loc_ref_id = 1')->fetch() ?: [];
    $out = [];
    foreach (crm_loc_ref_keys() as $c) $out[$c] = (float) ($ref["crm_loc_ref_$c"] ?? 0);
    $out['formation_option'] = (string) ($ref['crm_loc_ref_formation_option'] ?? 'A_parcours_paye');
    $out['formation_cout'] = (float) ($ref['crm_loc_ref_formation_cout'] ?? 30000);
    $out['formation_dette_pct'] = (float) ($ref['crm_loc_ref_formation_dette_pct'] ?? 100);
    $byPoste = [];
    foreach (db()->query('SELECT * FROM crm_loc_ref_lignes ORDER BY crm_loc_refl_poste, crm_loc_refl_id')->fetchAll() as $l) {
        $byPoste[$l['crm_loc_refl_poste']][] = [
            'id' => (int) $l['crm_loc_refl_id'], 'produit' => $l['crm_loc_refl_produit'],
            'modele' => (string) ($l['crm_loc_refl_modele'] ?? ''),
            'fournisseur' => $l['crm_loc_refl_fournisseur'],
            'qty' => (float) ($l['crm_loc_refl_qty'] ?? 1),
            'prixNet' => (float) $l['crm_loc_refl_prix_net'],
        ];
    }
    $postes = array_map(fn ($p) => [
        'code' => $p['crm_loc_refp_code'], 'libelle' => $p['crm_loc_refp_libelle'],
        'description' => (string) ($p['crm_loc_refp_description'] ?? ''), 'financement' => $p['crm_loc_refp_financement'],
        'apportPct' => (float) $p['crm_loc_refp_apport_pct'], 'confrontable' => (bool) $p['crm_loc_refp_confrontable'],
        'module' => $p['crm_loc_refp_module'], 'brut' => (float) $p['crm_loc_refp_brut'], 'echelle' => (float) $p['crm_loc_refp_echelle'],
        'lignes' => $byPoste[$p['crm_loc_refp_code']] ?? [],
    ], db()->query('SELECT * FROM crm_loc_ref_postes ORDER BY crm_loc_refp_position')->fetchAll());
    $prix = array_map(fn ($p) => [
        'ouvrage' => $p['crm_loc_refm_ouvrage'], 'libelle' => $p['crm_loc_refm_libelle'],
        'prixMin' => (float) $p['crm_loc_refm_prix_min'], 'prixNet' => (float) $p['crm_loc_refm_prix_net'],
        'surface' => $p['crm_loc_refm_surface'],
    ], db()->query('SELECT * FROM crm_loc_ref_prix_m2 ORDER BY crm_loc_refm_ouvrage')->fetchAll());
    $fours = array_map(fn ($f) => [
        'corps' => $f['crm_loc_reff_corps'], 'libelle' => $f['crm_loc_reff_libelle'],
        'entreprise' => $f['crm_loc_reff_entreprise'], 'reference' => $f['crm_loc_reff_reference'],
    ], db()->query('SELECT * FROM crm_loc_ref_fournisseurs ORDER BY crm_loc_reff_libelle')->fetchAll());
    return ['ref' => $out, 'postes' => $postes, 'prixM2' => $prix, 'fournisseurs' => $fours, 'pnl' => crm_loc_pnl()];
}

/** Moteur du simulateur — les formules de la documentation §6, côté serveur.
 *  Reconstruit le budget depuis le catalogue (Σ qty × prix par poste, modules
 *  selon le compteur — les échelles ne s'appliquent plus, décision client),
 *  applique le référentiel réseau et rend le scénario complet.
 *  C'est CE résultat que « Publier » fige sur la fiche. */
function crm_loc_simuler(array $r): array
{
    $reseau = crm_loc_ref_out();
    $ref = $reseau['ref'];
    $mens = function (float $P, float $tauxPct, float $nMois): float {
        if ($P <= 0 || $nMois <= 0) return 0.0;
        $t = $tauxPct / 100 / 12;
        return $t == 0.0 ? $P / $nMois : $P * $t / (1 - pow(1 + $t, -$nMois));
    };
    // Le scénario publié est celui de l'AFFINÉ : un devis saisi remplace
    // l'estimation du référentiel (décision client — recalcul sur l'affiné).
    $ovr = crm_loc_overrides((string) ($r['crm_loc_id'] ?? ''));
    $credit = 0.0; $leasing = 0.0;
    foreach ($reseau['postes'] as $p) {
        if ($p['module'] === 'cafe' && empty($r['crm_loc_module_cafe'])) continue;
        if ($p['module'] === 'producteur' && empty($r['crm_loc_module_producteur'])) continue;
        if ($p['code'] === 'provision') continue;   // recalculée ci-dessous, jamais additionnée telle quelle
        $brut = $p['brut'];
        if (!empty($p['lignes'])) { $brut = 0.0; foreach ($p['lignes'] as $l) $brut += $l['qty'] * $l['prixNet']; }
        if (isset($ovr['poste:' . $p['code']])) $brut = (float) $ovr['poste:' . $p['code']]['valeur'];
        if ($p['financement'] === 'leasing') $leasing += $brut; else $credit += $brut;
    }
    $credit += ($credit + $leasing) * $ref['provision_pct'] / 100;
    $budget = $credit + $leasing;
    $apport = $credit * $ref['apport_credit_pct'] / 100 + $leasing * $ref['apport_leasing_pct'] / 100;
    $pret = max(0.0, $apport - (float) ($r['crm_loc_apport_candidat'] ?? 0));
    $caM = (float) ($r['crm_loc_ca_annuel_plan'] ?? 0) / 12;
    $mCred = $mens($credit * (1 - $ref['apport_credit_pct'] / 100), $ref['credit_taux'], $ref['credit_duree_mois']);
    $mLeas = $mens($leasing * (1 - $ref['apport_leasing_pct'] / 100), $ref['leasing_taux'], $ref['leasing_duree_mois']);
    $mPret = $mens($pret, $ref['pret_marque_taux'], $ref['pret_marque_duree_mois']);
    return [
        'investissement_total' => round($budget, 2),
        'credit_montant' => round($credit, 2),
        'leasing_montant' => round($leasing, 2),
        'apport_exige' => round($apport, 2),
        'pret_marque' => round($pret, 2),
        'charge_mensuelle' => round($mCred + $mLeas + $mPret, 2),
        'taux_endettement' => $caM > 0 ? round((($mCred + $mPret) / $caM) * 100, 2) : 0,
        'ca_mensuel_plan' => round($caM, 2),
    ];
}

/** Croisement Implantations → Emplacements : le dossier est la SOURCE des
 *  chiffres (surface, CA plan, investissement publié, ouverture cible) ; à
 *  chaque sauvegarde/publication, l'emplacement public (cd_opportunities,
 *  page franchise) est réécrit au format d'affichage — plus de double saisie. */
function crm_loc_sync_opp(string $locId): void
{
    try {
        $st = db()->prepare('SELECT crm_loc_opp_id, crm_loc_surface_totale_m2, crm_loc_ca_annuel_plan, crm_loc_investissement_total, crm_loc_date_ouverture_cible FROM crm_loc WHERE crm_loc_id = ?');
        $st->execute([$locId]);
        $r = $st->fetch();
        if (!$r || $r['crm_loc_opp_id'] === null) return;
        $keur = function (float $v): string {
            if ($v >= 950000) return str_replace('.', ',', (string) round($v / 1000000, 1)) . ' M€';
            return number_format($v / 1000, 0, ',', ' ') . ' k€';
        };
        $sets = []; $vals = [];
        $surf = (float) ($r['crm_loc_surface_totale_m2'] ?? 0);
        if ($surf > 0) { $sets[] = 'surface = ?'; $vals[] = rtrim(rtrim(number_format($surf, 1, ',', ' '), '0'), ',') . ' m²'; }
        $ca = (float) ($r['crm_loc_ca_annuel_plan'] ?? 0);
        if ($ca > 0) { $sets[] = 'revenue = ?'; $vals[] = $keur($ca); }
        $inv = (float) ($r['crm_loc_investissement_total'] ?? 0);
        if ($inv > 0) { $sets[] = 'investment = ?'; $vals[] = $keur($inv); }
        $ouv = (string) ($r['crm_loc_date_ouverture_cible'] ?? '');
        if ($ouv !== '' && preg_match('/^(\d{4})-(\d{2})/', $ouv, $m)) { $sets[] = 'completion = ?'; $vals[] = 'T' . (int) ceil(((int) $m[2]) / 3) . ' ' . $m[1]; }
        if (!$sets) return;
        $vals[] = (int) $r['crm_loc_opp_id'];
        db()->prepare('UPDATE cd_opportunities SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($vals);
    } catch (Throwable $e) { /* la synchro n'empêche jamais la sauvegarde */ }
}

/** Chatbox espace candidat ↔ CRM : la table du fil. Le portail (app/api)
 *  crée la même table de son côté — DDL identique, IF NOT EXISTS des deux
 *  côtés, donc le premier arrivé la pose et l'autre passe son chemin. */
function ensure_crm_chat_schema(): void
{
    static $done = false;
    if ($done) return;
    db()->exec('CREATE TABLE IF NOT EXISTS crm_chat_messages (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        chat_email VARCHAR(190) NOT NULL,
        sender ENUM(\'consultant\', \'candidat\') NOT NULL,
        sender_name VARCHAR(120) NOT NULL DEFAULT \'\',
        body TEXT NOT NULL,
        kind VARCHAR(24) NOT NULL DEFAULT \'text\',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        read_by_crm TINYINT(1) NOT NULL DEFAULT 0,
        read_by_candidat TINYINT(1) NOT NULL DEFAULT 0,
        KEY idx_chat_email (chat_email, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    // Étape 2 (agent Mr Pierre) : la colonne kind arrive après coup sur les tables déjà posées.
    try { db()->exec("ALTER TABLE crm_chat_messages ADD COLUMN kind VARCHAR(24) NOT NULL DEFAULT 'text' AFTER body"); } catch (Throwable $e) { /* déjà là */ }
    // Questions posées par l'agent à chaque étape (une ligne = une question).
    db()->exec('CREATE TABLE IF NOT EXISTS crm_chat_stage_questions (
        stage_idx INT NOT NULL PRIMARY KEY,
        questions TEXT NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $done = true;
}

/** Le fil complet d'un candidat, du plus ancien au plus récent. */
function crm_chat_thread(string $email): array
{
    $st = db()->prepare('SELECT id, sender, sender_name, body, kind, created_at FROM crm_chat_messages WHERE chat_email = ? ORDER BY id');
    $st->execute([$email]);
    return array_map(fn ($r) => [
        'id' => (int) $r['id'], 'sender' => (string) $r['sender'],
        'senderName' => (string) $r['sender_name'], 'body' => (string) $r['body'],
        'kind' => (string) ($r['kind'] ?? 'text'),
        'createdAt' => (string) $r['created_at'],
    ], $st->fetchAll());
}

/** E-mail ultra-minimal au candidat (case « prévenir par e-mail » du panneau
 *  de chat) : « Mr Pierre vous a envoyé un message » + UN bouton-lien connecté
 *  (#chat=1&u=&k= — le portail se connecte tout seul et ouvre la bulle).
 *  Envoyé seulement pour le PREMIER non-lu d'une salve, jamais un par message. */
function chat_notify_candidate(string $email): void
{
    try {
        if (!smtp_configured()) return;
        $lien = crm_portal_url();
        try {
            $st = db()->prepare('SELECT * FROM crm_candidates WHERE email = ? LIMIT 1');
            $st->execute([$email]);
            $c = $st->fetch();
            if ($c) {
                $pw = followup_portal_password($email, $c);
                if ($pw !== '') $lien = crm_portal_url() . '#chat=1&u=' . rawurlencode($email) . '&k=' . rawurlencode($pw);
            }
        } catch (Throwable $e) { /* lien simple sans connexion automatique */ }
        $body = "Mr Pierre vous a envoyé un message.\n\n👉 Ouvrir la conversation : $lien";
        $err = null;
        smtp_send($email, 'Mr Pierre vous a envoyé un message', $body, $err, [], mail_html_for($body));
    } catch (Throwable $e) { /* la notification ne bloque jamais le fil */ }
}

/** Les questions d'étape de l'agent (chatbox), sous forme de liste propre. */
function crm_chat_stage_questions(int $idx): array
{
    $st = db()->prepare('SELECT questions FROM crm_chat_stage_questions WHERE stage_idx = ?');
    $st->execute([$idx]);
    $raw = (string) ($st->fetchColumn() ?: '');
    return array_values(array_filter(array_map('trim', preg_split('/\r?\n/', $raw) ?: []), fn ($q) => $q !== ''));
}

function appt_save(?int $id, array $b, ?string $user): int
{
    ensure_appt_meeting_schema();
    $statuses = ['prevu', 'confirme', 'annule', 'termine'];
    $title = mb_substr(trim((string) ($b['title'] ?? '')), 0, 200);
    if ($title === '') out(['error' => 'title_required'], 422);
    $start = normalize_dt($b['startsAt'] ?? '');
    if ($start === null) out(['error' => 'bad_start'], 422);
    // Le type de rendez-vous est obligatoire (téléphone / visio / visite physique).
    $type = (string) ($b['apptType'] ?? '');
    if (!in_array($type, APPT_TYPES, true)) out(['error' => 'appt_type_required'], 422);

    $f = [
        'prospect'  => isset($b['prospect']) && $b['prospect'] !== '' ? mb_substr((string) $b['prospect'], 0, 200) : null,
        'title'     => $title,
        'starts_at' => $start,
        'ends_at'   => normalize_dt($b['endsAt'] ?? ''),
        'location'  => isset($b['location']) && $b['location'] !== '' ? mb_substr((string) $b['location'], 0, 200) : null,
        'notes'     => isset($b['notes']) && $b['notes'] !== '' ? (string) $b['notes'] : null,
        'status'    => in_array($b['status'] ?? '', $statuses, true) ? $b['status'] : 'prevu',
        'appt_type' => $type,
        'meet_url'  => isset($b['meetUrl']) && $b['meetUrl'] !== '' ? mb_substr((string) $b['meetUrl'], 0, 500) : null,
        'host_name' => isset($b['hostName']) && $b['hostName'] !== '' ? mb_substr((string) $b['hostName'], 0, 160) : null,
        'host_email' => isset($b['hostEmail']) && $b['hostEmail'] !== '' ? mb_substr((string) $b['hostEmail'], 0, 190) : null,
        'host_phone' => isset($b['hostPhone']) && $b['hostPhone'] !== '' ? mb_substr((string) $b['hostPhone'], 0, 60) : null,
    ];
    $wasCreate = $id === null;
    $old = $wasCreate ? null : db()->query('SELECT starts_at, status FROM crm_appointments WHERE id = ' . (int) $id)->fetch();
    if ($wasCreate) {
        $f['created_by'] = $user !== null ? mb_substr($user, 0, 160) : null;
        $cols = implode(',', array_keys($f));
        $ph   = implode(',', array_fill(0, count($f), '?'));
        db()->prepare("INSERT INTO crm_appointments ($cols) VALUES ($ph)")->execute(array_values($f));
        $id = (int) db()->lastInsertId();
    } else {
        $set  = implode(', ', array_map(fn($k) => "$k = ?", array_keys($f)));
        $vals = array_values($f);
        $vals[] = $id;
        db()->prepare("UPDATE crm_appointments SET $set WHERE id = ?")->execute($vals);
    }

    $row = db()->query('SELECT * FROM crm_appointments WHERE id = ' . (int) $id)->fetch() ?: null;

    // Best-effort Google Calendar sync — a failure never loses the local RDV.
    if ($row && gcal_configured()) {
        try {
            $res = gcal_push($row, !empty($row['gcal_event_id']) ? (string) $row['gcal_event_id'] : null);
            if ($res) {
                db()->prepare('UPDATE crm_appointments SET gcal_event_id = ?, gcal_link = ? WHERE id = ?')
                    ->execute([$res['id'], $res['link'], $id]);
            }
        } catch (Throwable $e) { /* keep the local appointment even if sync fails */ }
        // Copie dans un 2e agenda (optionnel — ex. agenda d'équipe).
        $cal2 = setting('google_calendar_id_2');
        if ($cal2) {
            try {
                $ev2 = !empty($row['gcal_event_id_2']) ? (string) $row['gcal_event_id_2'] : null;
                $res2 = gcal_push($row, $ev2, (string) $cal2);
                if ($res2) db()->prepare('UPDATE crm_appointments SET gcal_event_id_2 = ? WHERE id = ?')->execute([$res2['id'], $id]);
            } catch (Throwable $e) { /* colonne absente ou agenda inaccessible : sans gravité */ }
        }
    }

    // Invitation .ics au candidat (best-effort) — à la création, ou si l'horaire /
    // le statut change (reprogrammation, annulation). Indépendant de Google.
    $changed = $wasCreate || ($old && ((string) $old['starts_at'] !== (string) ($row['starts_at'] ?? '')
        || (string) $old['status'] !== (string) ($row['status'] ?? '')));
    // UN seul e-mail au candidat, et c'est la case « Envoyer la confirmation »
    // qui en décide (notifyCandidate === false = rien). Le navigateur envoyait
    // le sien en plus : le candidat en recevait deux, et un même décoché.
    // Les annexes choisies dans la fenêtre partent avec celui-ci.
    $GLOBALS['appt_notified'] = null;
    $notify = !array_key_exists('notifyCandidate', $b) || !empty($b['notifyCandidate']);
    $annexIds = isset($b['attachDocumentIds']) && is_array($b['attachDocumentIds']) ? array_slice(array_values(array_filter($b['attachDocumentIds'], 'is_numeric')), 0, 10) : [];
    if ($row && $changed && $notify) {
        try { $GLOBALS['appt_notified'] = appt_notify_candidate($row, array_map('intval', $annexIds)); }
        catch (Throwable $e) { $GLOBALS['appt_notified'] = false; }
    }
    // Prévient la personne d'accueil (#9) — à la création, ou si l'horaire/statut change.
    if ($row) { try { appt_notify_host($row, $changed && !$wasCreate); } catch (Throwable $e) { /* jamais bloquant */ } }

    return (int) $id;
}

/* ===================== Messagerie (Module 6) ===================== */

/** True when an SMTP host + sender address are configured. */
function smtp_configured(): bool
{
    return setting('smtp_host') !== null && setting('smtp_from') !== null;
}

/* ===================== SMS (SMSAPI) =========================================
 * Un SMS accompagne l'envoi du dossier : le candidat sait qu'un e-mail part,
 * et ne le cherche pas trois jours plus tard dans ses indésirables.
 * Les identifiants vivent dans crm_settings ; le jeton n'est JAMAIS renvoyé au
 * navigateur (même règle que le mot de passe SMTP).
 * ========================================================================== */

/* Le SMS du premier e-mail (« je viens de vous envoyer un e-mail »), son
 * texte d'usine SMS_PREMIER_DEFAUT, la copie de supervision et le client
 * SMSAPI : lib/sms.php, partagé avec l'API de la page franchise. */
/** Numéro en copie (SMS_BCC_DEFAULT, lib/sms.php), ou '' si le réglage a été vidé volontairement. */
function sms_bcc(): string
{
    return sms_copie_numero(db());
}

/* ---- SMS par SMSAPI (api.smsapi.com) ---------------------------------------
 * Remplace Twilio (décision client). Deux réglages suffisent : un jeton OAuth
 * et un nom d'expéditeur validé chez SMSAPI. WhatsApp n'existe pas sur cette
 * API — les envois WhatsApp ont donc disparu, ils ne pouvaient plus partir. */
/**
 * Les adresses SMSAPI à essayer, dans l'ordre : la principale puis celle de
 * secours (api2), comme le recommande la documentation SMSAPI.
 *
 * La région se règle (Paramètres → SMS) parce que .com et .pl sont deux
 * plateformes séparées : un compte créé sur l'une n'existe pas sur l'autre.
 */
/* ---------------------------------------------------------------------------
 * Réponses SMS (SMSAPI « 2-way », client oct. 2026 — maquette validée).
 * Un NOM d'expéditeur (« AtelierBy ») ne peut pas recevoir de réponse : il faut
 * un numéro activé par SMSAPI. Case cochée + numéro saisi = les SMS partent de
 * ce numéro ; SMSAPI renvoie chaque réponse à /sms/recu?k=<clé> (Callback
 * « 2Way SMS » de son panneau), qui la range dans le fil du candidat retrouvé
 * par son numéro, la met « à traiter » et prévient l'équipe.
 * ------------------------------------------------------------------------- */
function sms_reponses_on(): bool
{
    return setting('sms_reponses') === '1' && trim((string) setting('sms_reponse_from')) !== '';
}
/** La clé de l'adresse de rappel : créée une fois, jamais devinable. */
function sms_reponse_cle(): string
{
    $k = trim((string) setting('sms_reponse_cle'));
    if ($k === '') { $k = bin2hex(random_bytes(16)); setting_put('sms_reponse_cle', $k); }
    return $k;
}
/** L'adresse à coller chez SMSAPI (vide tant que le CRM ne connaît pas son adresse publique). */
function sms_reponse_url(): string
{
    $base = rtrim((string) setting('crm_public_url'), '/');
    return $base === '' ? '' : $base . '/api/sms/recu?k=' . sms_reponse_cle();
}
/**
 * Une réponse arrive : le candidat est retrouvé par son numéro (dossier ouvert
 * d'abord, puis le plus récemment actif), le SMS rejoint son fil en non lu
 * (« 💬 Réponse SMS » dans « À traiter »), son activité avance, l'équipe est
 * prévenue. Numéro inconnu : rangé sans fiche (Messagerie), l'équipe prévenue.
 * `$id` (MsgId de SMSAPI) évite d'enregistrer deux fois un envoi rejoué.
 */
/** `crm_messages.channel` est un ENUM('email','note') : on y ajoute 'sms' (une fois). */
function msgs_canal_sms(): void
{
    static $fait = false;
    if ($fait) return;
    $fait = true;
    try {
        $col = db()->query("SHOW COLUMNS FROM crm_messages LIKE 'channel'")->fetch();
        if ($col && stripos((string) $col['Type'], 'enum') === 0 && stripos((string) $col['Type'], "'sms'") === false)
            db()->exec("ALTER TABLE crm_messages MODIFY channel ENUM('email','note','sms') NOT NULL DEFAULT 'email'");
    } catch (Throwable $e) { error_log('crm_messages.channel sms : ' . $e->getMessage()); }
}

function sms_recu_enregistrer(string $de, string $texte, string $vers = '', string $quand = '', string $id = ''): array
{
    msgs_canal_sms();
    $num = sms_e164('+' . preg_replace('/\D/', '', $de));
    $uid = $id !== '' ? 'sms:' . mb_substr($id, 0, 80) : '';
    if ($uid !== '') {
        try {
            $st = db()->prepare('SELECT id FROM crm_messages WHERE ext_uid = ? LIMIT 1');
            $st->execute([$uid]);
            if ($st->fetchColumn()) return ['ok' => true, 'deja' => true];
        } catch (Throwable $e) { /* colonne absente : pas de dédoublonnage */ }
    }
    $cand = null;
    if ($num !== '') {
        try {
            $l = [];
            foreach (db()->query("SELECT name, email, phone, zone, stage_idx, closed, last_activity_at FROM crm_candidates WHERE phone IS NOT NULL AND phone <> ''") as $c)
                if (sms_e164((string) $c['phone']) === $num) $l[] = $c;
            usort($l, fn ($a, $b) => ((int) $a['closed'] <=> (int) $b['closed']) ?: strcmp((string) $b['last_activity_at'], (string) $a['last_activity_at']));
            $cand = $l[0] ?? null;
        } catch (Throwable $e) { error_log('sms recu : ' . $e->getMessage()); }
    }
    $t = ctype_digit($quand) && (int) $quand > 1000000000 ? date('Y-m-d H:i:s', (int) $quand) : date('Y-m-d H:i:s');
    $nom = $cand ? (string) $cand['name'] : null;
    $vals = [$nom, 'entrant', 'sms', $vers !== '' ? '+' . preg_replace('/\D/', '', $vers) : null, $num !== '' ? $num : $de,
        'SMS reçu', mb_substr($texte, 0, 2000), 'recu', 'SMS,SMS reçu', $t];
    try {
        db()->prepare('INSERT INTO crm_messages (prospect, direction, channel, to_addr, from_addr, subject, body, status, tags, created_at, ext_uid) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([...$vals, $uid !== '' ? $uid : null]);
    } catch (Throwable $e) {
        db()->prepare('INSERT INTO crm_messages (prospect, direction, channel, to_addr, from_addr, subject, body, status, tags, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)')->execute($vals);
    }
    if ($nom !== null) {
        try { db()->prepare('UPDATE crm_candidates SET last_activity_at = NOW() WHERE name = ?')->execute([$nom]); } catch (Throwable $e) {}
        crm_bump_state_rev();
    }
    setting_put('sms_reponse_dernier', date('Y-m-d H:i:s'));
    audit_log('sms_recu', 'candidate', $nom ?? $num, ['car' => mb_strlen($texte)]);
    // L'équipe : aux adresses de « Prévenir à chaque nouveau lead ».
    if (smtp_configured()) {
        $url = rtrim((string) setting('crm_public_url'), '/');
        if ($cand) {
            $etapes = db()->query('SELECT name FROM crm_stages ORDER BY position')->fetchAll(PDO::FETCH_COLUMN);
            $i = max(0, min((int) $cand['stage_idx'], max(0, count($etapes) - 1)));
            $titre = "💬 $nom a répondu par SMS";
            $corps = "« $texte »\n\nÉtape " . ($i + 1) . '/' . count($etapes) . ' · ' . ($etapes[$i] ?? '') . ((string) $cand['zone'] !== '' ? ' · ' . $cand['zone'] : '')
                . ($url !== '' && (string) $cand['email'] !== '' ? "\n\n👉 Ouvrir sa fiche : $url/#candidat=" . rawurlencode((string) $cand['email']) : '');
        } else {
            $titre = '💬 SMS reçu d’un numéro inconnu';
            $corps = "Du $num : « $texte »\n\nAucune fiche ne porte ce numéro : le message est rangé dans la Messagerie du CRM.";
        }
        foreach (array_filter(array_map('trim', explode(',', (string) (setting('lead_mail_to') ?: 'franchise@atelierby.be'))), fn ($a) => filter_var($a, FILTER_VALIDATE_EMAIL)) as $dest) {
            $err = null;
            if (!smtp_send($dest, "[CRM] $titre", $corps, $err, [], mail_html_for($corps))) error_log("sms recu e-mail $dest : $err");
        }
    }
    return ['ok' => true, 'candidat' => $nom];
}

/** « Hannut — Place Henri Hallet » → « Hannut » : la variable {ville} des messages. */
function lieu_ville(string $lieu): string
{
    $v = trim((string) preg_split('/\s+[—–-]\s+/u', $lieu)[0]);
    return mb_strtolower($v) === 'en attente' ? '' : $v;
}

function sms_api_hosts(): array
{
    return sms_api_hotes(db());
}

function sms_configured(): bool
{
    return trim((string) setting('smsapi_token')) !== ''
        && trim((string) setting('smsapi_from')) !== '';
}

/* sms_e164 (numéro → E.164) : lib/sms.php. */

/**
 * Envoie un SMS. Renvoie ['ok' => bool, 'error' => string, 'sid' => string].
 * Aucune exception ne remonte : l'échec d'un SMS ne doit jamais faire échouer
 * l'envoi de l'e-mail qu'il accompagne.
 *
 * @param bool $whatsapp Conservé pour les appelants existants : SMSAPI ne
 *                       propose pas WhatsApp sur cette API. La demande est
 *                       refusée explicitement plutôt que traitée en SMS —
 *                       envoyer par un autre tuyau que celui demandé serait
 *                       pire qu'un refus.
 */
function sms_api_send(string $to, string $text, bool $whatsapp = false, bool $suivi = false): array
{
    if ($whatsapp) return ['ok' => false, 'error' => 'whatsapp_indisponible'];
    if (!sms_configured()) return ['ok' => false, 'error' => 'not_configured'];
    // Le client SMSAPI est dans lib/sms.php : l'API de la page franchise envoie
    // le SMS du premier e-mail par le même (accusé automatique, envoi groupé).
    // `$suivi` : SMSAPI renverra l'accusé de l'opérateur (/sms/statut).
    return sms_api_envoyer(db(), $to, $text, $suivi);
}

/** Texte du SMS du premier e-mail (POST /sms sans texte), variables résolues. */
function sms_dossier_text(string $candidate): string
{
    // Dans la langue du candidat (repli : le français, faute de traduction).
    $tpl = tr_text(db(), sms_premier_modele(db()), candidate_lang($candidate), true, 'sms');
    $first = trim(explode(' ', trim($candidate))[0] ?? '');
    return str_replace(['{prenom}', '{nom}', '{moi}'], [$first, trim($candidate), sms_moi_consultant()], $tpl);
}

/** {moi} d'un SMS envoyé depuis le CRM : le prénom du compte connecté (à défaut, le signataire réglé). */
function sms_moi_consultant(): string
{
    $u = crm_current_user();
    $p = trim((string) (preg_split('/\s+/', trim((string) ($u['name'] ?? ''))) ?: [''])[0]);
    return $p !== '' ? $p : sms_premier_moi(db());
}

/**
 * Send a plain-text e-mail through the configured SMTP server (fsockopen;
 * STARTTLS or implicit SSL + AUTH LOGIN). Returns true on success; on failure
 * fills $err with a short reason.
 */
/**
 * @param array $attachments Liste de ['filename' => string, 'mime' => string, 'data' => raw bytes].
 */
/* ---- Habillage HTML des e-mails (charte L'Atelier By, compatible messageries) ---- */

/** URL absolue du site (réglable, sinon déduite de la requête). */
function mail_base_url(): string
{
    $u = trim((string) setting('site_url'));
    if ($u !== '') return rtrim($u, '/');
    $scheme = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') ? 'https' : 'http';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    return $scheme . '://' . $host;
}

/** URL absolue du logo pour les e-mails (les messageries exigent une URL absolue). */
function mail_logo_url(): string
{
    $u = trim((string) setting('mail_logo_url'));
    return $u !== '' ? $u : mail_base_url() . '/crm/img/logo.png';
}


/** @font-face Gotham (URL absolue) — pour les messageries qui chargent les polices web ;
 *  les autres retombent proprement sur la pile système via font-family. */
function mail_font_css(): string
{
    $b = mail_base_url();
    return "@font-face{font-family:'Gotham';src:url('" . $b . "/crm/fonts/Gotham_Regular_New.otf') format('opentype');font-weight:400;font-style:normal;}"
        . "@font-face{font-family:'Gotham';src:url('" . $b . "/crm/fonts/Gotham_Medium.otf') format('opentype');font-weight:500 800;font-style:normal;}";
}

/** Les e-mails sortants sont-ils habillés en HTML ? (par défaut : oui). */
function mail_html_enabled(): bool
{
    $v = setting('mail_html');
    return $v === null ? true : in_array((string) $v, ['1', 'true', 'on'], true);
}

/** Mise en page e-mail par défaut — charte, à base de tableaux + styles en ligne. */
function default_mail_layout(): string
{
    return <<<'HTML'
<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light only"><style>{{police}}</style></head>
<body style="margin:0;padding:0;background:#F4EFE8;-webkit-text-size-adjust:100%;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F4EFE8;">
<tr><td align="center" style="padding:24px 12px;">
  <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width:600px;max-width:600px;background:#ffffff;border-radius:14px;overflow:hidden;border-top:4px solid #8D1D2C;font-family:'Gotham',-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
    <tr><td style="padding:28px 32px 8px;">
      <img src="{{logo}}" alt="L'Atelier By" width="150" style="display:block;border:0;height:auto;max-width:150px;">
    </td></tr>
    <tr><td style="padding:14px 32px 28px;color:#232220;font-size:15px;line-height:1.6;">
      {{contenu}}
    </td></tr>
    <tr><td style="padding:18px 32px;background:#F9F6F1;border-top:1px solid #ececec;color:#8A847C;font-size:12px;line-height:1.5;">
      <strong style="color:#232220;">L'Atelier By</strong> — Recrutement franchise<br>
      <a href="mailto:franchise@atelierby.be" style="color:#8D1D2C;text-decoration:none;">franchise@atelierby.be</a>
    </td></tr>
  </table>
  <div style="color:#B8B2A8;font-size:11px;padding:14px 0;font-family:'Gotham',-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">Cet e-mail vous est adressé par L'Atelier By.</div>
</td></tr>
</table>
</body></html>
HTML;
}

/** Convertit un corps texte (avec sauts de ligne) en HTML e-mail : paragraphes, <br>, liens. */
/**
 * Libellé lisible d'un lien dans un e-mail.
 *
 * Un candidat ne doit pas recevoir « https://crm.atelierby.be/espace-candidat/
 * #form=4&u=bensaid.florence%40yahoo.com&k=2JU8MH45SB » : c'est illisible, ça
 * expose son adresse et sa clé d'accès, et ça ressemble à un lien piégé. Le
 * lien reste le même — seul le texte affiché change.
 */
function mail_link_label(string $url, string $lang = 'fr'): string
{
    $u = html_entity_decode($url, ENT_QUOTES, 'UTF-8');
    // Libellés dans la langue du candidat (dictionnaire de lib/traduction.php).
    if (strpos($u, 'form=') !== false || strpos($u, '#q=') !== false) return tr_ui('btn.formulaire', $lang);
    if (strpos($u, 'chat=') !== false) return tr_ui('btn.conversation', $lang);
    if (strpos($u, 'calendar.google') !== false || strpos($u, '/calendar/') !== false) return tr_ui('btn.calendrier', $lang);
    if (strpos($u, 'espace-candidat') !== false || strpos($u, 'acces=') !== false) return tr_ui('btn.espace', $lang);
    // « #q= » est la page PUBLIQUE d'un questionnaire. Elle était rangée avec
    // l'espace candidat : le lien du questionnaire arrivait donc chez le
    // candidat sous le bouton « Mon espace candidat », alors que l'aperçu du
    // CRM annonçait « Ici notre formulaire ». Deux boutons, deux noms, un seul
    // lien — c'est l'aperçu qui avait raison.
    if (strpos($u, 'form=') !== false || strpos($u, '#q=') !== false) return 'Ici notre formulaire';
    if (strpos($u, 'chat=') !== false) return 'Ouvrir la conversation';
    if (strpos($u, 'calendar.google') !== false || strpos($u, '/calendar/') !== false) return 'Ajouter à mon calendrier';
    if (strpos($u, 'espace-candidat') !== false || strpos($u, 'acces=') !== false) return 'Mon espace candidat';
    // Rien de connu : le nom de domaine suffit, la chaîne complète non.
    $host = (string) (parse_url($u, PHP_URL_HOST) ?: $u);
    return preg_replace('/^www\./', '', $host);
}

/**
 * Couleur d'un lien — MÊMES RÈGLES que mailLinkColor() côté CRM.
 *
 * Deux familles, deux couleurs, parce qu'elles se ressemblaient trop : le
 * questionnaire de l'étape et l'accès à l'espace candidat produisaient un
 * bouton bordeaux identique, et on ne pouvait pas dire lequel on regardait.
 * Le questionnaire passe en apricot ; l'espace candidat garde le ruby.
 *
 * Le texte suit : blanc sur ruby, brun foncé sur apricot — du blanc sur
 * apricot tombe à 2,6:1 de contraste, illisible pour beaucoup de monde.
 *
 * @return array{0:string,1:string} [fond, couleur du texte]
 */
function mail_link_colors(string $url): array
{
    $u = html_entity_decode($url, ENT_QUOTES, 'UTF-8');
    // Même ordre que mail_link_label() : l'adresse d'un questionnaire contient
    // AUSSI « espace-candidat », c'est le questionnaire qui l'emporte.
    if (strpos($u, 'form=') !== false || strpos($u, '#q=') !== false) return ['#E38A3C', '#232220'];
    return ['#8D1D2C', '#ffffff'];
}

function mail_bouton(string $url, string $label): string
{
    [$bg, $fg] = mail_link_colors(html_entity_decode($url, ENT_QUOTES, 'UTF-8'));
    return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:8px 0 20px;"><tr><td align="center">'
        . '<a href="' . $url . '" style="display:inline-block;width:300px;max-width:92%;box-sizing:border-box;text-align:center;background:' . $bg . ';color:' . $fg . ';text-decoration:none;font-weight:600;font-size:14px;padding:13px 18px;border-radius:999px;font-family:\'Gotham\',-apple-system,\'Segoe UI\',Roboto,Helvetica,Arial,sans-serif;">' . $label . '</a>'
        . '</td></tr></table>';
}

function text_to_email_html(string $text, string $lang = 'fr'): string
{
    $html = '';
    foreach (preg_split('/\n{2,}/', trim($text)) as $raw) {
        $raw = trim((string) $raw);
        if ($raw === '') continue;
        // Bloc « 👉 Libellé : URL » seul sur sa ligne → bouton charte centré.
        if (preg_match('#^👉\s*(.+?)\s*:\s*(https?://\S+)$#u', $raw, $m)) {
            $lbl = htmlspecialchars($m[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $url = htmlspecialchars($m[2], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html .= mail_bouton($url, $lbl);
            continue;
        }
        // Une ligne qui n'est QU'une URL devient le même bouton, avec un
        // libellé déduit du lien.
        if (preg_match('#^(https?://\S+)$#', $raw, $m)) {
            $url = htmlspecialchars($m[1], ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $lbl = htmlspecialchars(mail_link_label($m[1], $lang), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
            $html .= mail_bouton($url, $lbl);
            continue;
        }
        $b = htmlspecialchars($raw, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        // Lien au fil du texte : le lien reste entier dans href, mais le texte
        // affiché devient lisible.
        $b = preg_replace_callback('#(https?://[^\s<]+)#', static function (array $m) use ($lang): string {
            // Au fil du texte, le fond est blanc : c'est la couleur du TEXTE qui
            // porte le code, et l'apricot y serait trop pâle — on prend sa
            // version foncée, même famille, contraste tenu.
            $famille = mail_link_colors($m[1])[0] === '#E38A3C' ? '#A75F16' : '#8D1D2C';
            return '<a href="' . $m[1] . '" style="color:' . $famille . ';font-weight:600;">'
                . htmlspecialchars(mail_link_label($m[1], $lang), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') . '</a>';
        }, $b);
        $html .= '<p style="margin:0 0 14px;">' . str_replace("\n", '<br>', $b) . '</p>';
    }
    return $html !== '' ? $html : '<p style="margin:0;">&nbsp;</p>';
}

/** Injecte le contenu HTML dans la mise en page e-mail ; résout {{logo}} (URL absolue) et {{contenu}}. */
function apply_mail_layout(string $layout, string $contentHtml): string
{
    $l = trim($layout) !== '' ? $layout : default_mail_layout();
    $l = preg_replace_callback('/\{\{?\s*police\s*\}?\}/', fn() => mail_font_css(), $l);
    $l = preg_replace_callback('/\{\{?\s*logo\s*\}?\}/', fn() => mail_logo_url(), $l);
    $done = false;
    $l = preg_replace_callback('/\{\{?\s*contenu\s*\}?\}/', function () use ($contentHtml, &$done) {
        if ($done) return '';
        $done = true;
        return $contentHtml;
    }, $l);
    return $done ? $l : $l . "\n" . $contentHtml;
}

/** Version HTML habillée d'un corps texte, ou null si l'habillage HTML est désactivé. */
function mail_html_for(string $bodyText, string $lang = 'fr'): ?string
{
    if (!mail_html_enabled()) return null;
    $layout = trim((string) setting('mail_layout')) !== '' ? (string) setting('mail_layout') : default_mail_layout();
    return apply_mail_layout(mail_layout_lang($layout, $lang), text_to_email_html($bodyText, $lang));
}

/**
 * Pied de la mise en page dans la langue du destinataire. Les phrases de la
 * mise en page PAR DÉFAUT sont remplacées par leur version du dictionnaire
 * (lib/traduction.php) ; un texte personnalisé dans Paramètres reste tel
 * quel — on ne fait pas traduire du HTML de mise en page par l'IA.
 */
/** Langue d'un candidat (par son nom de fiche) ; 'fr' si inconnu. */
function candidate_lang(?string $name): string
{
    if ($name === null || $name === '') return 'fr';
    try {
        ensure_crm_marketing_schema();
        $st = db()->prepare('SELECT lang FROM crm_candidates WHERE name = ? LIMIT 1');
        $st->execute([$name]);
        return tr_lang($st->fetchColumn() ?: 'fr');
    } catch (Throwable $e) { return 'fr'; }
}

/** Langue d'un candidat par son e-mail ; 'fr' si inconnu. */
function candidate_lang_by_email(?string $email): string
{
    if ($email === null || trim($email) === '') return 'fr';
    try {
        ensure_crm_marketing_schema();
        $st = db()->prepare('SELECT lang FROM crm_candidates WHERE email = ? LIMIT 1');
        $st->execute([trim($email)]);
        return tr_lang($st->fetchColumn() ?: 'fr');
    } catch (Throwable $e) { return 'fr'; }
}

function mail_layout_lang(string $layout, string $lang): string
{
    $lang = tr_lang($lang);
    if ($lang === 'fr') return $layout;
    $layout = str_replace('<html lang="fr"', '<html lang="' . $lang . '"', $layout);
    return str_replace(
        ['Recrutement franchise', "Cet e-mail vous est adressé par L'Atelier By."],
        [tr_ui('mail.signature', $lang), tr_ui('mail.adresse_par', $lang)],
        $layout
    );
}

const MAIL_BCC_DEFAULT = 'franchiseatelier@gmail.com';

/**
 * Adresses en copie cachée sur TOUS les envois.
 *
 * Réglable dans les Paramètres (« Copie cachée »), avec une valeur par défaut :
 * l'archive de l'équipe doit exister sans que personne ait à y penser. En Cci
 * et non en Cc — le candidat n'a pas à voir qui d'autre est destinataire.
 */
function mail_bcc_list(string $to, array $cc = []): array
{
    $raw = setting('mail_bcc');
    if ($raw === null) $raw = MAIL_BCC_DEFAULT;      // jamais réglé : le défaut
    $out = [];
    foreach (preg_split('/[,;\s]+/', (string) $raw) as $a) {
        $a = trim($a);
        if ($a === '' || !filter_var($a, FILTER_VALIDATE_EMAIL)) continue;
        if (strcasecmp($a, $to) === 0) continue;                       // déjà destinataire
        foreach ($cc as $c) if (strcasecmp($a, (string) $c) === 0) continue 2;
        if (!in_array($a, $out, true)) $out[] = $a;
    }
    return $out;
}

/**
 * Réponse d'un serveur SMTP, ramenée à une ligne lisible.
 *
 * « authentification SMTP refusée » tout court est un cul-de-sac : c'est la
 * réponse du serveur qui dit s'il faut un mot de passe d'application, si le
 * compte est bloqué, ou si l'authentification est désactivée côté hébergeur.
 */
function smtp_reply_short(string $raw): string
{
    $t = trim(preg_replace('/\s+/', ' ', $raw));
    // Les codes de début de ligne n'apprennent rien de plus que $code.
    $t = preg_replace('/^\d{3}[- ]/', '', $t);
    return mb_substr($t, 0, 200);
}

/**
 * @param string|null $reply Réponse finale du serveur après DATA. Elle contient
 *   presque toujours l'identifiant de file du message (« queued as … ») : c'est
 *   la seule prise pour retrouver un e-mail accepté par le serveur mais jamais
 *   arrivé. Sans elle, « envoyé » et « perdu » se ressemblent.
 */
function smtp_send(string $to, string $subject, string $bodyText, ?string &$err, array $attachments = [], ?string $htmlBody = null, array $cc = [], ?string &$reply = null): bool
{
    // Copies carbone : adresses valides uniquement, dédoublonnées.
    $cc = array_values(array_unique(array_filter(array_map('trim', $cc), fn ($c) => filter_var($c, FILTER_VALIDATE_EMAIL) && strcasecmp($c, $to) !== 0)));
    $host = trim((string) setting('smtp_host'));
    $port = (int) (setting('smtp_port') ?: 587);
    $user = setting('smtp_user');
    $pass = setting('smtp_pass');
    $from = (string) setting('smtp_from');
    $secure = strtolower((string) (setting('smtp_secure') ?: 'tls'));   // tls | ssl | none
    $fromName = (string) (setting('smtp_from_name') ?: "L'Atelier By");

    // Tolerate a scheme prefix pasted from hosting docs (e.g. "tls://smtp.host",
    // "ssl://smtp.host"): derive the secure mode from it and keep only the host.
    if (preg_match('#^(tls|ssl|smtps|smtp)://#i', $host, $mm)) {
        $scheme = strtolower($mm[1]);
        if ($scheme === 'ssl' || $scheme === 'smtps') $secure = 'ssl';
        elseif ($scheme === 'tls') $secure = 'tls';
        $host = (string) preg_replace('#^\w+://#', '', $host);
    }

    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) { $err = 'destinataire invalide'; return false; }

    $transport = ($secure === 'ssl') ? "ssl://{$host}" : $host;
    $fp = @fsockopen($transport, $port, $errno, $errstr, 20);
    if (!$fp) { $err = "connexion SMTP échouée : {$errstr}"; return false; }
    stream_set_timeout($fp, 20);

    // Write a command (skip on empty) then read one full (multi-line) reply.
    $send = function (string $cmd) use ($fp): array {
        if ($cmd !== '') fwrite($fp, $cmd . "\r\n");
        $data = '';
        while (($line = fgets($fp, 515)) !== false) {
            $data .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        return [(int) substr($data, 0, 3), $data];
    };
    $ehlo = (string) ($_SERVER['SERVER_NAME'] ?? 'localhost');
    $fail = function (string $m) use ($fp, &$err): bool { $err = $m; @fclose($fp); return false; };

    [$code] = $send('');                                    // server greeting
    if ($code !== 220) return $fail("accueil SMTP inattendu ({$code})");

    [$code] = $send("EHLO {$ehlo}");
    if ($code !== 250) { [$code] = $send("HELO {$ehlo}"); if ($code !== 250) return $fail("EHLO refusé ({$code})"); }

    if ($secure === 'tls') {
        [$code] = $send('STARTTLS');
        if ($code !== 220) return $fail("STARTTLS refusé ({$code})");
        if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) return $fail('échec du chiffrement TLS');
        [$code] = $send("EHLO {$ehlo}");
        if ($code !== 250) return $fail("EHLO (TLS) refusé ({$code})");
    }

    if ($user !== null && $pass !== null) {
        [$code, $rep] = $send('AUTH LOGIN');
        if ($code !== 334) return $fail("AUTH refusé ({$code}) — " . smtp_reply_short($rep));
        [$code, $rep] = $send(base64_encode($user));
        if ($code !== 334) return $fail('utilisateur SMTP refusé — ' . smtp_reply_short($rep));
        [$code, $rep] = $send(base64_encode($pass));
        if ($code !== 235) return $fail('authentification SMTP refusée — ' . smtp_reply_short($rep));
    }

    [$code, $rep] = $send("MAIL FROM:<{$from}>");
    if ($code !== 250) return $fail("MAIL FROM refusé ({$code}) — " . smtp_reply_short($rep));
    [$code] = $send("RCPT TO:<{$to}>");
    if ($code !== 250 && $code !== 251) return $fail("RCPT TO refusé ({$code})");
    // Copie cachée : destinataire supplémentaire, sans en-tête. Un refus ne
    // fait pas échouer l'envoi — l'archive compte moins que le message.
    foreach (mail_bcc_list($to, $cc) as $b) $send("RCPT TO:<{$b}>");
    foreach ($cc as $c) {
        [$code] = $send("RCPT TO:<{$c}>");
        if ($code !== 250 && $code !== 251) return $fail("RCPT Cc refusé ({$code}) : {$c}");
    }
    [$code] = $send('DATA');
    if ($code !== 354) return $fail("DATA refusé ({$code})");

    $encSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
    $encName    = '=?UTF-8?B?' . base64_encode($fromName) . '?=';
    $body = str_replace(["\r\n", "\r", "\n"], "\r\n", $bodyText);   // CRLF normalisé

    $baseHeaders =
        "From: {$encName} <{$from}>\r\n" .
        "To: <{$to}>\r\n" .
        ($cc ? 'Cc: ' . implode(', ', array_map(fn ($c) => "<{$c}>", $cc)) . "\r\n" : '') .
        "Subject: {$encSubject}\r\n" .
        'Date: ' . date('r') . "\r\n" .
        "MIME-Version: 1.0\r\n";

    // Bloc « contenu » du message : texte seul, ou alternative texte + HTML (habillage charte).
    $hasHtml = ($htmlBody !== null && trim((string) $htmlBody) !== '');
    if ($hasHtml) {
        $htmlN = str_replace(["\r\n", "\r", "\n"], "\r\n", (string) $htmlBody);
        $alt = 'alt_' . bin2hex(random_bytes(9));
        $contentType = "Content-Type: multipart/alternative; boundary=\"{$alt}\"\r\n";
        $contentBody = "--{$alt}\r\n" .
            "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" . $body . "\r\n\r\n" .
            "--{$alt}\r\n" .
            "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" . $htmlN . "\r\n\r\n" .
            "--{$alt}--\r\n";
    } else {
        $contentType = "Content-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit\r\n";
        $contentBody = $body;
    }

    if (empty($attachments)) {
        $headers = $baseHeaders . $contentType;
        // dot-stuffing (lignes commençant par '.')
        $data = preg_replace('/^\./m', '..', $contentBody);
        fwrite($fp, $headers . "\r\n" . $data . "\r\n.\r\n");
    } else {
        $boundary = 'atby_' . bin2hex(random_bytes(12));
        $headers = $baseHeaders . "Content-Type: multipart/mixed; boundary=\"{$boundary}\"\r\n";
        $mime = "--{$boundary}\r\n" . $contentType . "\r\n" . $contentBody . "\r\n";
        foreach ($attachments as $a) {
            $fname = (string) ($a['filename'] ?? 'piece-jointe');
            $mimeType = (string) ($a['mime'] ?? 'application/octet-stream');
            $encFname = '=?UTF-8?B?' . base64_encode($fname) . '?=';
            $enc = chunk_split(base64_encode((string) ($a['data'] ?? '')));   // lignes de 76 car. + CRLF
            $mime .= "--{$boundary}\r\n" .
                "Content-Type: {$mimeType}; name=\"{$encFname}\"\r\n" .
                "Content-Transfer-Encoding: base64\r\n" .
                "Content-Disposition: attachment; filename=\"{$encFname}\"\r\n\r\n" .
                $enc . "\r\n";
        }
        $mime .= "--{$boundary}--\r\n";
        $mime = preg_replace('/^\./m', '..', $mime);      // dot-stuffing global (n'affecte que le texte)
        fwrite($fp, $headers . "\r\n" . $mime . ".\r\n");
    }
    [$code, $rep] = $send('');
    if ($code !== 250) return $fail("message refusé ({$code}) — " . smtp_reply_short($rep));
    $reply = smtp_reply_short($rep);

    $send('QUIT');
    @fclose($fp);
    return true;
}

function msg_row(array $r): array
{
    return [
        'id'        => (int) $r['id'],
        'prospect'  => $r['prospect'],
        'direction' => $r['direction'],
        'channel'   => $r['channel'],
        'to'        => $r['to_addr'],
        'cc'        => $r['cc_addr'] ?? null,
        'from'      => $r['from_addr'],
        'subject'   => $r['subject'],
        'body'      => $r['body'],
        'status'    => $r['status'],
        'error'     => $r['error'],
        'tags'      => isset($r['tags']) && $r['tags'] !== '' ? array_values(array_filter(explode(',', (string) $r['tags']))) : [],
        'read'      => array_key_exists('read_at', $r) ? ($r['read_at'] !== null) : true,
        'hidden'    => array_key_exists('hidden', $r) ? (bool) $r['hidden'] : false,
        'createdBy' => $r['created_by'],
        'createdAt' => $r['created_at'],
        // Accusé de l'opérateur d'un SMS envoyé (lib/sms.php) : null = pas suivi.
        'smsStatut'   => isset($r['sms_statut']) && $r['sms_statut'] !== '' ? (string) $r['sms_statut'] : null,
        'smsStatutAt' => $r['sms_statut_at'] ?? null,
    ];
}

/** Nombre d'e-mails reçus non lus (pastille de la Messagerie). */
function msgs_unread_count(): int
{
    // Une note interne (appel consigné, arrêt, requalification) n'est pas un
    // e-mail reçu : elle ne doit jamais allumer le compteur de la Messagerie.
    return (int) db()->query("SELECT COUNT(*) FROM crm_messages WHERE direction='entrant' AND channel <> 'note' AND read_at IS NULL AND hidden = 0")->fetchColumn();
}

/** Marque tous les e-mails reçus comme lus. */
function msgs_mark_read(): int
{
    $st = db()->prepare("UPDATE crm_messages SET read_at = NOW() WHERE direction='entrant' AND read_at IS NULL");
    $st->execute();
    return $st->rowCount();
}

/** All messages, optionally filtered by prospect, oldest first (thread order). */
/**
 * Rattache les e-mails reçus (sans prospect) à un candidat dont l'adresse a
 * été renseignée après coup : from_addr == email du candidat. Idempotent
 * (ne touche que prospect vide), appelé à l'affichage et à la relève.
 */
/**
 * Rattache les e-mails entrants à leur candidat, par adresse.
 *
 * Une requête, pas une par candidat : la boucle d'avant exécutait autant
 * d'UPDATE qu'il y a de fiches — quatre cents fiches, quatre cents requêtes,
 * à CHAQUE ouverture de la messagerie. Le coût grandissait avec le fichier, ce
 * qui est exactement l'inverse de ce qu'on veut.
 *
 * Et rien du tout quand il n'y a rien à rattacher : le cas courant.
 */
function backfill_incoming_prospects(): void
{
    try {
        $reste = db()->query(
            "SELECT 1 FROM crm_messages
              WHERE direction = 'entrant' AND (prospect IS NULL OR prospect = '')
                AND from_addr IS NOT NULL AND from_addr <> '' LIMIT 1"
        )->fetchColumn();
        if (!$reste) return;
        db()->exec(
            "UPDATE crm_messages m
                JOIN crm_candidates c ON LOWER(c.email) = LOWER(m.from_addr)
               SET m.prospect = c.name
             WHERE m.direction = 'entrant' AND (m.prospect IS NULL OR m.prospect = '')
               AND c.email IS NOT NULL AND c.email <> ''"
        );
    } catch (Throwable $e) { /* rattachement impossible : la liste reste lisible */ }
}

/* ==================================================================
 * PREMIER E-MAIL DE CONTACT — qui l'a reçu, qui ne l'a pas reçu ?
 *
 * Client, oct. 2026 : « je ne sais pas qui a reçu le premier et qui ne l'a
 * pas reçu ». Maquette B retenue : une colonne « 1er e-mail » sur chaque
 * ligne du Parcours, déduite de la messagerie — jamais saisie.
 *
 * Un « e-mail revenu » (rebond : « Undelivered », « Non remis »…) arrive dans
 * la boîte de l'équipe, envoyé par mailer-daemon : la relève IMAP le rangeait
 * sans fiche. Il est maintenant lu une fois : l'adresse refusée, la raison du
 * serveur, et la fiche qui porte cette adresse (étiquette « Rebond »).
 * ================================================================== */

/** Ce qui ressemble à un rebond — en SQL, pour ne relire que ceux-là. */
const REBOND_SQL = "(LOWER(from_addr) LIKE 'mailer-daemon@%' OR LOWER(from_addr) LIKE 'postmaster@%'
    OR subject LIKE '%Undeliver%' OR subject LIKE '%Delivery Status Notification%' OR subject LIKE '%Non remis%'
    OR subject LIKE '%non distribu%' OR subject LIKE '%Mail delivery failed%' OR subject LIKE '%Returned mail%'
    OR subject LIKE '%failure notice%' OR subject LIKE '%Unzustellbar%' OR subject LIKE '%Onbestelbaar%')";

/**
 * Lit un rebond : l'adresse refusée et la raison donnée par le serveur.
 * null = pas un échec (« Delay », « Action: delayed » : le serveur réessaie
 * encore). $connues = adresses des fiches : à défaut d'en-tête
 * « Final-Recipient », c'est la première adresse de candidat citée qui est
 * retenue — le rebond cite aussi la nôtre et celle du démon d'envoi.
 */
function rebond_lire(string $sujet, string $texte, array $connues): ?array
{
    if (preg_match('/\bdela(y|yed)\b|retard|warning|avertissement/i', $sujet) || preg_match('/^Action:\s*delayed/mi', $texte)) return null;
    $adresse = '';
    if (preg_match('/^(?:Final|Original)-Recipient:\s*rfc822;\s*<?([^\s<>;]+@[^\s<>;]+)>?/mi', $texte, $m)) $adresse = strtolower(rtrim($m[1], '.'));
    if ($adresse === '' || !isset($connues[$adresse])) {
        preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $texte, $tous);
        foreach ($tous[0] ?? [] as $a) {
            $a = strtolower(rtrim($a, '.'));
            if (isset($connues[$a])) { $adresse = $a; break; }
        }
        // Aucune fiche : l'adresse refusée telle que le serveur la nomme
        // (« <x@y.be>: host … said: 550 … »), pour la Messagerie.
        if ($adresse === '' && preg_match('/^<([^\s<>]+@[^\s<>]+)>:/m', $texte, $m)) $adresse = strtolower($m[1]);
    }
    $motif = '';
    if (preg_match('/^Diagnostic-Code:\s*(?:smtp|x-[\w-]+);\s*(.+(?:\R[ \t]+.+)*)/mi', $texte, $m)) $motif = $m[1];
    elseif (preg_match('/\b([45]\d\d[ -][45]\.\d{1,3}\.\d{1,3}\b.*)/', $texte, $m)) $motif = $m[1];
    elseif (preg_match('/(address not found|adresse (?:est )?introuvable|user unknown|unknown user|does not exist|n\'existe pas|mailbox (?:unavailable|full|is full)|over quota|quota exceeded|no such user|recipient rejected|domain not found|host or domain name not found)[^\n]*/i', $texte, $m)) $motif = $m[0];
    elseif (preg_match('/\b(5\d\d\b.*)/', $texte, $m)) $motif = $m[1];
    $motif = mb_substr(trim((string) preg_replace('/\s+/', ' ', $motif)), 0, 160);
    return ['adresse' => $adresse, 'motif' => $motif];
}

/**
 * Range les rebonds pas encore lus : étiquette « Rebond », adresse refusée
 * dans to_addr, raison dans error, fiche dans prospect (quand l'adresse est
 * celle d'un candidat). Chacun n'est lu qu'une fois (étiquette posée même
 * sans fiche). `$extra` : texte brut complet par id, quand la relève l'a sous
 * la main (partie « delivery-status » comprise). Renvoie le nombre de rebonds
 * rattachés à une fiche — leur état change : les onglets ouverts relisent.
 */
function rebonds_rattacher(array $extra = []): int
{
    try {
        $rows = db()->query("SELECT id, subject, body FROM crm_messages
                              WHERE direction = 'entrant' AND channel = 'email' AND (tags IS NULL OR tags = '') AND " . REBOND_SQL . "
                              ORDER BY id LIMIT 200")->fetchAll();
        if (!$rows) return 0;
        $connues = [];
        foreach (db()->query("SELECT name, LOWER(TRIM(email)) AS e FROM crm_candidates WHERE email IS NOT NULL AND email <> '' ORDER BY id") as $c) $connues[(string) $c['e']] = (string) $c['name'];
        $up = db()->prepare('UPDATE crm_messages SET tags = ?, to_addr = ?, error = ?, prospect = COALESCE(?, prospect) WHERE id = ?');
        $lies = 0;
        foreach ($rows as $r) {
            $lu = rebond_lire((string) $r['subject'], (string) $r['body'] . "\n" . (string) ($extra[(int) $r['id']] ?? ''), $connues);
            if ($lu === null) { $up->execute(['Retard', null, null, null, (int) $r['id']]); continue; }
            $nom = $lu['adresse'] !== '' ? ($connues[$lu['adresse']] ?? null) : null;
            $up->execute(['Rebond', $lu['adresse'] !== '' ? mb_substr($lu['adresse'], 0, 190) : null, $lu['motif'] !== '' ? $lu['motif'] : null, $nom, (int) $r['id']]);
            if ($nom !== null) $lies++;
        }
        if ($lies > 0) db()->exec("INSERT INTO crm_settings (skey, svalue) VALUES ('state_seen', '1')
                                   ON DUPLICATE KEY UPDATE svalue = CAST(svalue AS UNSIGNED) + 1");
        return $lies;
    } catch (Throwable $e) {
        error_log('rebonds: ' . $e->getMessage());
        return 0;
    }
}

/**
 * Le premier e-mail de contact de chaque fiche, par nom :
 *   ['premier' => 1er e-mail parti (n'importe quelle adresse, '' = aucun),
 *    'etat' => ['statut' => …, …]].
 * Statuts, du plus sûr au plus inquiétant :
 *   recu   — preuve qu'il l'a reçu : questionnaire rempli, lien du
 *            questionnaire ouvert, ou réponse par e-mail, APRÈS le 1er envoi ;
 *   parti  — accepté par le serveur d'envoi, pas encore de signe ;
 *   revenu — un rebond est arrivé APRÈS le dernier envoi à cette adresse ;
 *   echec  — rien n'est parti à cette adresse, seulement des échecs ;
 *   jamais — rien n'a été tenté à cette adresse (import silencieux, fiche
 *            encodée sans e-mail d'étape, adresse corrigée depuis) ;
 *   sans_adresse.
 * Un message compte pour la fiche par son nom (la messagerie la lie ainsi)
 * OU par l'adresse : un e-mail parti à une ANCIENNE adresse ne compte pas
 * pour la nouvelle.
 */
function premier_mail_etats(PDO $pdo): array
{
    $fiches = [];
    try {
        foreach ($pdo->query('SELECT name, email FROM crm_candidates') as $c) $fiches[(string) $c['name']] = mb_strtolower(trim((string) $c['email']));
    } catch (Throwable $e) { return []; }
    $parNom = []; $parAdr = [];
    try {
        foreach ($pdo->query("SELECT id, prospect, LOWER(TRIM(to_addr)) AS a, status, error, subject, created_by, created_at
                                FROM crm_messages WHERE direction = 'sortant' AND channel = 'email' ORDER BY created_at, id") as $m) {
            $r = ['id' => (int) $m['id'], 'a' => (string) $m['a'], 'ok' => in_array((string) $m['status'], ['envoye', 'sent'], true),
                  'brouillon' => (string) $m['status'] === 'brouillon', 'err' => (string) ($m['error'] ?? ''),
                  'sujet' => (string) ($m['subject'] ?? ''), 'par' => (string) ($m['created_by'] ?? ''), 'at' => (string) $m['created_at']];
            if ((string) $m['prospect'] !== '') $parNom[(string) $m['prospect']][] = $r;
            if ($r['a'] !== '') $parAdr[$r['a']][] = $r;
        }
    } catch (Throwable $e) { return []; }
    // Rebonds rangés par rebonds_rattacher (étiquette « Rebond »).
    $rebNom = []; $rebAdr = [];
    try {
        foreach ($pdo->query("SELECT prospect, LOWER(TRIM(to_addr)) AS a, error, created_at FROM crm_messages
                               WHERE direction = 'entrant' AND channel = 'email' AND tags = 'Rebond' ORDER BY created_at") as $m) {
            $r = ['a' => (string) $m['a'], 'motif' => (string) ($m['error'] ?? ''), 'at' => (string) $m['created_at']];
            if ((string) $m['prospect'] !== '') $rebNom[(string) $m['prospect']][] = $r;
            if ($r['a'] !== '') $rebAdr[$r['a']][] = $r;
        }
    } catch (Throwable $e) { /* sans rebonds */ }
    // Ses réponses par e-mail : relevées par IMAP ou notées à la main — pas
    // le message laissé sur la page franchise, ni un rebond.
    $repond = [];
    try {
        foreach ($pdo->query("SELECT prospect, MAX(created_at) AS t FROM crm_messages
                               WHERE direction = 'entrant' AND channel = 'email' AND prospect IS NOT NULL AND prospect <> ''
                                 AND (tags IS NULL OR tags NOT IN ('Rebond', 'Retard')) AND COALESCE(created_by, '') <> 'Formulaire site'
                               GROUP BY prospect") as $m) $repond[(string) $m['prospect']] = (string) $m['t'];
    } catch (Throwable $e) { /* messagerie absente */ }
    $rempli = [];
    try { foreach ($pdo->query('SELECT LOWER(TRIM(email)) AS e, MAX(submitted_at) AS t FROM crm_form_answers GROUP BY e') as $m) $rempli[(string) $m['e']] = (string) $m['t']; }
    catch (Throwable $e) { /* aucun questionnaire */ }
    $ouvert = [];
    try { foreach ($pdo->query('SELECT LOWER(TRIM(email)) AS e, MAX(opened_at) AS t FROM crm_form_tokens WHERE opened_at IS NOT NULL GROUP BY e') as $m) $ouvert[(string) $m['e']] = (string) $m['t']; }
    catch (Throwable $e) { /* colonne pas encore créée */ }

    $out = [];
    foreach ($fiches as $nom => $e) {
        // Ses messages, sans doublon (trouvés par le nom ET par l'adresse).
        $msgs = [];
        foreach (array_merge($parNom[$nom] ?? [], $e !== '' ? ($parAdr[$e] ?? []) : []) as $r) $msgs[$r['id']] = $r;
        usort($msgs, fn ($x, $y) => strcmp($x['at'], $y['at']) ?: $x['id'] <=> $y['id']);
        $premier = '';
        foreach ($msgs as $r) if ($r['ok']) { $premier = $r['at']; break; }
        if ($e === '') { $out[$nom] = ['premier' => $premier, 'etat' => ['statut' => 'sans_adresse']]; continue; }
        $ici = array_values(array_filter($msgs, fn ($r) => $r['a'] === '' || $r['a'] === $e));
        $ok = array_values(array_filter($ici, fn ($r) => $r['ok']));
        if (!$ok) {
            $ko = array_values(array_filter($ici, fn ($r) => !$r['ok']));
            if ($ko) {
                $k = end($ko);
                $out[$nom] = ['premier' => $premier, 'etat' => ['statut' => 'echec', 'at' => $k['at'], 'n' => count($ko), 'sujet' => $k['sujet'],
                    'motif' => $k['brouillon'] ? "non parti : l'e-mail n'était pas connecté" : ($k['err'] !== '' ? mb_substr($k['err'], 0, 160) : "refusé par le serveur d'envoi")]];
                continue;
            }
            $autre = array_values(array_filter($msgs, fn ($r) => $r['ok']));
            $out[$nom] = ['premier' => $premier, 'etat' => ['statut' => 'jamais'] + ($autre ? ['ancienne' => $autre[0]['a'], 'at' => $autre[0]['at']] : [])];
            continue;
        }
        $p = $ok[0]; $d = end($ok);
        $base = ['at' => $p['at'], 'par' => $p['par'], 'sujet' => $p['sujet'], 'n' => count($ok), 'dernier' => $d['at']];
        // Preuves de réception, postérieures au 1er envoi à cette adresse.
        $preuves = [];
        if (($rempli[$e] ?? '') >= $p['at']) $preuves[] = ['type' => 'formulaire', 'at' => $rempli[$e]];
        if (($repond[$nom] ?? '') !== '' && strtotime($repond[$nom]) > strtotime($p['at']) + 60) $preuves[] = ['type' => 'reponse', 'at' => $repond[$nom]];
        if (($ouvert[$e] ?? '') >= $p['at']) $preuves[] = ['type' => 'lien', 'at' => $ouvert[$e]];
        // Rebond pour CETTE adresse, arrivé après le dernier envoi — et que
        // rien n'a démenti depuis (il a répondu par un autre chemin…).
        $rb = null;
        foreach (array_merge($rebNom[$nom] ?? [], $rebAdr[$e] ?? []) as $r) {
            if (($r['a'] === '' || $r['a'] === $e) && $r['at'] >= $d['at'] && ($rb === null || $r['at'] > $rb['at'])) $rb = $r;
        }
        if ($rb !== null && !array_filter($preuves, fn ($x) => $x['at'] > $rb['at'])) {
            $out[$nom] = ['premier' => $premier, 'etat' => ['statut' => 'revenu', 'revenuAt' => $rb['at'], 'motif' => $rb['motif']] + $base];
            continue;
        }
        $out[$nom] = ['premier' => $premier, 'etat' => ($preuves ? ['statut' => 'recu', 'preuve' => $preuves[0]] : ['statut' => 'parti']) + $base];
    }
    return $out;
}

/**
 * Documents d'une étape d'un candidat, prêts à joindre à un e-mail.
 * Fichiers téléversés joints tels quels ; documents générés joints en .html.
 * Plafonné à ~18 Mo cumulés pour rester livrable.
 * @return array<int, array{filename:string, mime:string, data:string}>
 */
function stage_document_attachments(string $prospect, string $stageLabel): array
{
    if (trim($prospect) === '' || trim($stageLabel) === '') return [];
    $out = [];
    $total = 0;
    $max = 18 * 1024 * 1024;
    $st = db()->prepare('SELECT id, name, body, file_path, mime, template_id FROM crm_documents WHERE prospect = ? AND stage_label = ? ORDER BY id');
    $st->execute([$prospect, $stageLabel]);
    $tplSeen = [];   // annexes de modèle jointes une seule fois
    $etudeVue = false;
    foreach ($st->fetchAll() as $d) {
        $name = trim((string) ($d['name'] ?? '')) ?: 'document';
        if (!empty($d['file_path'])) {                               // fichier téléversé
            $path = __DIR__ . '/../uploads/documents/' . basename((string) $d['file_path']);
            if (!is_file($path)) continue;
            $data = (string) @file_get_contents($path);
            if ($data === '') continue;
            $ext = pathinfo((string) $d['file_path'], PATHINFO_EXTENSION);
            $fname = ($ext && !preg_match('/\.' . preg_quote($ext, '/') . '$/i', $name)) ? "$name.$ext" : $name;
            $mime = (string) ($d['mime'] ?: 'application/octet-stream');
        } else {                                                     // document généré (corps HTML)
            $html = (string) ($d['body'] ?? '');
            if (trim($html) === '') continue;
            $data = "<!doctype html><meta charset=\"utf-8\"><title>" . htmlspecialchars($name) . "</title>\n" . $html;
            $fname = "$name.html";
            $mime = 'text/html';
        }
        $total += strlen($data);
        if ($total > $max) break;
        // `key` : l'identité stable de la pièce, pour que l'aperçu puisse en
        // décocher une et que l'envoi retrouve exactement celle-là.
        $out[] = ['filename' => $fname, 'mime' => $mime, 'data' => $data, 'key' => 'doc:' . (int) $d['id']];
        // Annexes du modèle dont ce document est issu (ex. annexes du DIP).
        $tplId = isset($d['template_id']) && $d['template_id'] !== null ? (int) $d['template_id'] : 0;
        if ($tplId > 0 && !isset($tplSeen[$tplId])) {
            $tplSeen[$tplId] = true;
            $pieces = template_annex_files($tplId);
            // Annexe 4 du DIP : l'étude complète de l'emplacement, une fois.
            if (!$etudeVue && template_joint_etude($tplId)) { $etudeVue = true; $pieces = array_merge($pieces, etude_emplacement_piece($prospect)); }
            foreach ($pieces as $a) {
                $total += strlen((string) $a['data']);
                if ($total > $max) break 2;
                $out[] = $a;
            }
        }
    }
    return $out;
}

/**
 * Une pièce jointe par sa clé (`sf:<id>` annexe d'étape, `tf:<id>` annexe de
 * modèle, `doc:<id>` document) : ['filename', 'mime', 'data'] — lue par les
 * MÊMES fonctions que l'envoi. Null si introuvable ou vide.
 */
function piece_par_cle(string $cle): ?array
{
    if (!preg_match('/^(sf|tf|doc|etude):(\d+)$/', $cle, $m)) return null;
    $id = (int) $m[2];
    if ($m[1] === 'doc') return single_document_attachment($id)[0] ?? null;
    if ($m[1] === 'etude') return etude_par_opp($id)[0] ?? null;
    ensure_upload_fallback_schema();
    $table = $m[1] === 'sf' ? 'crm_stage_files' : 'crm_template_files';
    $dossier = $m[1] === 'sf' ? 'stage-files' : 'template-files';
    try {
        $st = db()->prepare("SELECT name, file_path, mime, data FROM $table WHERE id = ? LIMIT 1");
        $st->execute([$id]);
        $r = $st->fetch();
    } catch (Throwable $e) { return null; }
    if (!$r) return null;
    $data = contenu_annexe($r, $dossier);
    if ($data === '') return null;
    $name = trim((string) ($r['name'] ?? '')) ?: 'annexe';
    $ext = pathinfo((string) (($r['file_path'] ?? '') ?: $name), PATHINFO_EXTENSION);
    if ($ext && !preg_match('/\.' . preg_quote($ext, '/') . '$/i', $name)) $name .= '.' . $ext;
    return ['filename' => $name, 'mime' => (string) ($r['mime'] ?: 'application/octet-stream'), 'data' => $data];
}

/** Un document précis (par id), prêt à joindre à un e-mail — + annexes de son modèle. */
function single_document_attachment(int $id): array
{
    $st = db()->prepare('SELECT name, body, file_path, mime, template_id, prospect FROM crm_documents WHERE id = ?');
    $st->execute([$id]);
    $d = $st->fetch();
    if (!$d) return [];
    $out = [];
    $name = trim((string) ($d['name'] ?? '')) ?: 'document';
    if (!empty($d['file_path'])) {
        $path = __DIR__ . '/../uploads/documents/' . basename((string) $d['file_path']);
        $data = is_file($path) ? (string) @file_get_contents($path) : '';
        if ($data !== '') {
            $ext = pathinfo((string) $d['file_path'], PATHINFO_EXTENSION);
            $fname = ($ext && !preg_match('/\.' . preg_quote($ext, '/') . '$/i', $name)) ? "$name.$ext" : $name;
            $out[] = ['filename' => $fname, 'mime' => (string) ($d['mime'] ?: 'application/octet-stream'), 'data' => $data, 'key' => 'doc:' . $id];
        }
    } else {
        $html = (string) ($d['body'] ?? '');
        if (trim($html) !== '') {
            $data = preg_match('/<!doctype|<html/i', $html)
                ? $html
                : "<!doctype html><meta charset=\"utf-8\"><title>" . htmlspecialchars($name) . "</title>\n" . $html;
            $out[] = ['filename' => "$name.html", 'mime' => 'text/html', 'data' => $data, 'key' => 'doc:' . $id];
        }
    }
    $tplId = isset($d['template_id']) && $d['template_id'] !== null ? (int) $d['template_id'] : 0;
    if ($out && $tplId > 0) {
        foreach (template_annex_files($tplId) as $a) $out[] = $a;
        if (template_joint_etude($tplId) && trim((string) ($d['prospect'] ?? '')) !== '') {
            foreach (etude_emplacement_piece((string) $d['prospect']) as $a) $out[] = $a;
        }
    }
    return $out;
}

/** Annexes PDF fixes attachées à une étape (par index), prêtes à joindre. */
/**
 * Les trois interrupteurs de pièces jointes d'une étape.
 *
 * Position inconnue ou colonnes absentes : tout à `true`, c'est-à-dire le
 * comportement d'avant le réglage. Une garde qui échoue ne doit pas se
 * traduire par un e-mail amputé de ses annexes.
 */
function stage_attach_flags(?int $pos): array
{
    $tout = ['docs' => true, 'files' => true, 'prep' => true];
    if ($pos === null) return $tout;
    try {
        $st = db()->prepare('SELECT attach_candidate_docs, attach_stage_files, attach_next_prep FROM crm_stages WHERE position = ? LIMIT 1');
        $st->execute([$pos]);
        $r = $st->fetch();
        if (!$r) return $tout;
        return [
            'docs'  => (int) ($r['attach_candidate_docs'] ?? 1) === 1,
            'files' => (int) ($r['attach_stage_files'] ?? 1) === 1,
            'prep'  => (int) ($r['attach_next_prep'] ?? 1) === 1,
        ];
    } catch (Throwable $e) { return $tout; }
}

/** Position d'une étape depuis son libellé (null si introuvable). */
function stage_pos_by_name(string $name): ?int
{
    if (trim($name) === '') return null;
    try {
        $st = db()->prepare('SELECT position FROM crm_stages WHERE name = ? LIMIT 1');
        $st->execute([$name]);
        $p = $st->fetchColumn();
        return $p === false ? null : (int) $p;
    } catch (Throwable $e) { return null; }
}

/**
 * Les pièces jointes d'un e-mail d'étape, calculées par LA MÊME règle que
 * l'envoi — c'est ce qui permet à l'aperçu de ne pas mentir. Renvoie les
 * métadonnées seulement (nom, taille, origine), jamais le binaire.
 */
function stage_attachments_list(?string $prospect, ?string $stageLabel, ?int $stageIdx, ?int $nextIdx, ?string $lang = null): array
{
    $pos = $stageIdx ?? ($stageLabel !== null ? stage_pos_by_name($stageLabel) : null);
    $f = stage_attach_flags($pos);
    // Même langue que l'envoi (msg_create) : celle transmise, sinon celle de
    // la fiche — l'aperçu ne doit pas promettre une annexe qui ne partira pas.
    if ($lang === null && $prospect !== null) $lang = candidate_lang($prospect);
    $out = [];
    $add = function (array $items, string $origine) use (&$out) {
        foreach ($items as $a) {
            $out[] = ['name' => (string) $a['filename'], 'size' => strlen((string) $a['data']), 'origine' => $origine, 'key' => (string) ($a['key'] ?? ''),
                      'lang' => (string) ($a['lang'] ?? ''), 'repli' => (string) ($a['repli'] ?? '')];
        }
    };
    if ($f['docs'] && $prospect !== null && $stageLabel !== null && $stageLabel !== '') {
        $add(stage_document_attachments($prospect, $stageLabel), 'candidat');
    }
    if ($f['files'] && $stageIdx !== null) $add(stage_annex_files($stageIdx, '', $lang), 'etape');
    if ($f['prep'] && $nextIdx !== null && $nextIdx !== $stageIdx) $add(stage_annex_files($nextIdx, 'Préparation', $lang), 'suivante');
    return $out;
}

/**
 * Colonne de repli : le contenu du fichier, en base.
 *
 * Le disque n'est pas toujours accessible en écriture — un déploiement rsync
 * laisse souvent le dossier d'upload à un autre propriétaire que PHP, et
 * l'utilisateur voit « dossier non accessible en écriture » sans rien pouvoir
 * y faire depuis l'application. On garde le disque quand il marche (c'est plus
 * léger), et on tombe en base quand il refuse.
 */
/**
 * La colonne de repli est-elle utilisable sur cette table ?
 *
 * On tente l'ajout une fois, puis on VÉRIFIE. Avaler l'échec en silence était
 * une faute : sur un hébergement sans privilège ALTER, la colonne n'existe
 * pas, l'insertion la référence quand même, et l'utilisateur reçoit une
 * erreur 500 opaque là où il attendait son PDF.
 */
function upload_data_col(string $table): bool
{
    static $cache = [];
    if (isset($cache[$table])) return $cache[$table];
    $ok = false;
    try {
        $ok = (bool) db()->query("SHOW COLUMNS FROM `$table` LIKE 'data'")->fetch();
        if (!$ok) {
            try { db()->exec("ALTER TABLE `$table` ADD COLUMN data LONGBLOB NULL"); } catch (Throwable $e) { /* pas le droit */ }
            $ok = (bool) db()->query("SHOW COLUMNS FROM `$table` LIKE 'data'")->fetch();
        }
    } catch (Throwable $e) { $ok = false; }
    return $cache[$table] = $ok;
}

function ensure_upload_fallback_schema(): void
{
    upload_data_col('crm_stage_files');
    upload_data_col('crm_template_files');
    stage_files_lang_col();
}

/**
 * Langue d'une annexe d'étape (`crm_stage_files.lang`) : vide = toutes les
 * langues, sinon fr / nl / en — la présentation en néerlandais ne part qu'aux
 * candidats néerlandophones. Règle d'envoi : `tr_annexes_langue()`
 * (traduction.php, trois copies). Colonne créée ici, une fois.
 */
function stage_files_lang_col(): bool
{
    static $ok = null;
    if ($ok !== null) return $ok;
    try {
        $ok = (bool) db()->query("SHOW COLUMNS FROM crm_stage_files LIKE 'lang'")->fetch();
        if (!$ok) {
            db()->exec('ALTER TABLE crm_stage_files ADD COLUMN lang CHAR(2) NULL');
            $ok = true;
        }
    } catch (Throwable $e) { $ok = false; }
    return $ok;
}

/** Langue saisie pour une annexe : '' (toutes) ou fr / nl / en. */
function stage_file_lang_clean($v): string
{
    $v = strtolower(trim((string) $v));
    return in_array($v, ['fr', 'nl', 'en'], true) ? $v : '';
}

/** Ce que le serveur permet vraiment — pour diagnostiquer un upload qui refuse. */
function upload_diag(): array
{
    $d = [];
    foreach (['stage-files', 'template-files'] as $sous) {
        $dir = __DIR__ . '/../uploads/' . $sous;
        $d['dossiers'][$sous] = [
            'chemin' => $dir,
            'existe' => is_dir($dir),
            'inscriptible' => is_dir($dir) && is_writable($dir),
        ];
    }
    $d['repli_base'] = [
        'crm_stage_files' => upload_data_col('crm_stage_files'),
        'crm_template_files' => upload_data_col('crm_template_files'),
    ];
    $d['php'] = [
        'upload_max_filesize' => ini_get('upload_max_filesize'),
        'post_max_size' => ini_get('post_max_size'),
        'file_uploads' => ini_get('file_uploads') ? 'on' : 'off',
    ];
    try { $d['mysql']['max_allowed_packet'] = (int) db()->query("SELECT @@max_allowed_packet")->fetchColumn(); }
    catch (Throwable $e) { $d['mysql']['max_allowed_packet'] = null; }
    $ok = ($d['dossiers']['stage-files']['inscriptible'] ?? false) || ($d['repli_base']['crm_stage_files'] ?? false);
    $d['verdict'] = $ok
        ? "Un téléversement d'annexe d'étape peut aboutir."
        : "Aucun chemin disponible : ni disque inscriptible, ni colonne de repli en base (privilège ALTER manquant ?).";
    return $d;
}

/**
 * Range un fichier téléversé : sur le disque si possible, en base sinon.
 *
 * @return array{path:string,data:?string} `path` vide = le contenu est en base.
 */
function ranger_fichier_upload(array $f, string $sousDossier, string $ext): array
{
    $dir = __DIR__ . '/../uploads/' . $sousDossier;
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    if (is_dir($dir) && is_writable($dir)) {
        $nom = bin2hex(random_bytes(6)) . '.' . $ext;
        if (@move_uploaded_file($f['tmp_name'], "$dir/$nom")) {
            return ['path' => '/crm/uploads/' . $sousDossier . '/' . $nom, 'data' => null];
        }
    }
    // Disque indisponible : on garde le fichier en base plutôt que de refuser.
    $data = (string) @file_get_contents($f['tmp_name']);
    if ($data === '') return ['path' => '', 'data' => null];
    return ['path' => '', 'data' => $data];
}

/** Le contenu d'une annexe : depuis la base si elle y est, sinon depuis le disque. */
function contenu_annexe(array $r, string $sousDossier): string
{
    if (isset($r['data']) && $r['data'] !== null && $r['data'] !== '') return (string) $r['data'];
    $fp = (string) ($r['file_path'] ?? '');
    if ($fp === '') return '';
    $path = __DIR__ . '/../uploads/' . $sousDossier . '/' . basename($fp);
    return is_file($path) ? (string) @file_get_contents($path) : '';
}

/**
 * $lang : langue du candidat destinataire — seules ses annexes partent
 * (`tr_annexes_langue`). null = toutes, sans filtre (appelants sans candidat).
 */
function stage_annex_files(int $stageIdx, string $prefix = '', ?string $lang = null): array
{
    ensure_upload_fallback_schema();
    $out = [];
    $st = db()->prepare('SELECT * FROM crm_stage_files WHERE stage_idx = ? ORDER BY id');
    $st->execute([$stageIdx]);
    $rows = $st->fetchAll();
    if ($lang !== null) $rows = tr_annexes_langue($rows, $lang);
    foreach ($rows as $f) {
        $data = contenu_annexe($f, 'stage-files');
        if ($data === '') continue;
        $name = trim((string) ($f['name'] ?? '')) ?: 'annexe';
        // Le nom d'origine porte l'extension quand le fichier vit en base.
        $ext = pathinfo((string) ($f['file_path'] ?: $name), PATHINFO_EXTENSION);
        if ($ext && !preg_match('/\.' . preg_quote($ext, '/') . '$/i', $name)) $name .= '.' . $ext;
        $out[] = ['filename' => ($prefix ? $prefix . ' — ' : '') . $name, 'mime' => (string) ($f['mime'] ?: 'application/octet-stream'), 'data' => $data, 'key' => 'sf:' . (int) $f['id'],
                  'lang' => stage_file_lang_clean($f['lang'] ?? ''), 'repli' => (string) ($f['repli'] ?? '')];
    }
    return $out;
}

/** Liste des annexes d'étape (métadonnées, sans le binaire). */
function stage_files_all(): array
{
    ensure_upload_fallback_schema();
    // Jamais SELECT * : la colonne `data` peut porter des Mo par fichier.
    $lg = stage_files_lang_col() ? 'lang' : 'NULL AS lang';
    $rows = db()->query("SELECT id, stage_idx, name, file_path, mime, created_at, $lg FROM crm_stage_files ORDER BY stage_idx, id")->fetchAll();
    return array_map(fn ($r) => [
        'id' => (int) $r['id'], 'stageIdx' => (int) $r['stage_idx'], 'name' => $r['name'],
        'lang' => stage_file_lang_clean($r['lang'] ?? ''),
        // Rangé en base : pas d'URL sur le disque, c'est la route qui sert.
        'fileUrl' => ((string) $r['file_path'] !== '' ? $r['file_path'] : '/crm/api/stage-files/' . (int) $r['id'] . '/raw'),
        'mime' => $r['mime'], 'createdAt' => $r['created_at'],
    ], $rows);
}

/** Décrit une erreur d'upload PHP en message lisible (avec les limites serveur). */
function upload_error_detail(int $code): string
{
    switch ($code) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return 'Fichier trop volumineux pour le serveur (limite upload_max_filesize = '
                . (ini_get('upload_max_filesize') ?: '?') . ', post_max_size = ' . (ini_get('post_max_size') ?: '?') . ').';
        case UPLOAD_ERR_PARTIAL:   return 'Téléversement interrompu (fichier partiel).';
        case UPLOAD_ERR_NO_FILE:   return 'Aucun fichier reçu.';
        case UPLOAD_ERR_NO_TMP_DIR:return "Dossier temporaire PHP absent sur le serveur.";
        case UPLOAD_ERR_CANT_WRITE:return "Écriture disque impossible sur le serveur.";
        case UPLOAD_ERR_EXTENSION: return 'Téléversement bloqué par une extension PHP.';
        default:                   return 'Erreur de téléversement (code ' . $code . ').';
    }
}

/** Téléverse une annexe PDF pour une étape ; renvoie son id. */
function stage_file_upload(array $b): int
{
    // Cas fréquent OVH : le POST dépasse post_max_size → $_FILES ET $_POST arrivent vides.
    if (empty($_FILES['file'])) {
        $len = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($len > 0 && empty($_POST) && empty($_FILES)) {
            out(['error' => 'too_large', 'detail' =>
                'Le fichier dépasse la limite du serveur (post_max_size = ' . (ini_get('post_max_size') ?: '?')
                . ', upload_max_filesize = ' . (ini_get('upload_max_filesize') ?: '?') . ').'], 413);
        }
        out(['error' => 'no_file', 'detail' => 'Aucun fichier reçu par le serveur.'], 422);
    }
    $f = $_FILES['file'];
    $code = (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($code !== UPLOAD_ERR_OK) {
        $tooBig = in_array($code, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
        out(['error' => $tooBig ? 'too_large' : 'upload_failed', 'detail' => upload_error_detail($code)], $tooBig ? 413 : 422);
    }
    $ext = strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION));
    $allowed = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
    if (!isset($allowed[$ext])) out(['error' => 'bad_type', 'detail' => 'Type non accepté (' . ($ext ?: 'inconnu') . '). Formats : PDF, JPG, PNG, WEBP, DOCX.'], 422);
    if ((int) $f['size'] > 25 * 1024 * 1024) out(['error' => 'too_large', 'detail' => 'Fichier supérieur à 25 Mo.'], 413);
    $range = ranger_fichier_upload($f, 'stage-files', $ext);
    $enBase = $range['path'] === '' && $range['data'] !== null;
    if ($range['path'] === '' && $range['data'] === null) {
        out(['error' => 'save_failed', 'detail' => "Le fichier n'a pas pu être lu à la réception."], 500);
    }
    // Le disque a refusé ET la base ne peut pas prendre le relais : on le dit
    // en nommant les deux causes, au lieu d'un 500 muet.
    if ($enBase && !upload_data_col('crm_stage_files')) {
        out(['error' => 'no_storage', 'detail' => "Le dossier d'upload n'est pas inscriptible ET la colonne de secours en base n'a pas pu être créée (privilège ALTER manquant). Ouvrez /crm/api/uploads/diag pour le détail."], 500);
    }
    $label = mb_substr(trim((string) ($b['name'] ?? ($f['name'] ?? 'Annexe'))), 0, 200) ?: 'Annexe';
    // Le nom garde son extension quand le contenu vit en base : c'est elle qui
    // nomme la pièce jointe et qui dit au candidat ce qu'il ouvre.
    if ($enBase && !preg_match('/\.' . preg_quote($ext, '/') . '$/i', $label)) $label .= '.' . $ext;
    // Colonne de langue vérifiée AVANT l'INSERT : un ALTER fait après remet
    // lastInsertId à zéro — la route répondait id 0 et la langue se perdait.
    $lg = stage_file_lang_clean($b['lang'] ?? '');
    $avecLang = stage_files_lang_col();
    try {
        if ($enBase) {
            db()->prepare('INSERT INTO crm_stage_files (stage_idx, name, file_path, mime, data) VALUES (?,?,?,?,?)')
                ->execute([(int) ($b['stageIdx'] ?? 0), $label, '', $allowed[$ext], $range['data']]);
        } else {
            db()->prepare('INSERT INTO crm_stage_files (stage_idx, name, file_path, mime) VALUES (?,?,?,?)')
                ->execute([(int) ($b['stageIdx'] ?? 0), $label, $range['path'], $allowed[$ext]]);
        }
        $id = (int) db()->lastInsertId();
        if ($lg !== '' && $avecLang) {
            db()->prepare('UPDATE crm_stage_files SET lang = ? WHERE id = ?')->execute([$lg, $id]);
        }
    } catch (Throwable $e) {
        // Cause la plus fréquente ici : le paquet MySQL est plus petit que le
        // fichier. On la nomme, elle se règle en une ligne de configuration.
        out(['error' => 'db_failed', 'detail' => "Enregistrement en base refusé : " . $e->getMessage()], 500);
    }
    return $id;
}

/** Types qu'une annexe d'étape accepte (ceux de stage_file_upload). */
const ANNEXE_ETAPE_TYPES = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp',
    'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];

/**
 * Une annexe d'étape à partir d'un contenu déjà sur le serveur (document de la
 * bibliothèque) : rangée comme un téléversement — sur le disque si possible,
 * en base sinon. Renvoie son id, ou un message d'erreur.
 *
 * @return array{id:int}|array{error:string}
 */
function annexe_etape_depuis_contenu(int $stageIdx, string $nom, string $ext, string $data, string $lang): array
{
    ensure_upload_fallback_schema();
    $ext = strtolower($ext);
    if (!isset(ANNEXE_ETAPE_TYPES[$ext])) return ['error' => "Type « $ext » non accepté comme annexe d'étape (PDF, JPG, PNG, WEBP, DOCX)."];
    if ($data === '') return ['error' => 'Fichier vide ou introuvable sur le serveur.'];
    $chemin = '';
    $dir = __DIR__ . '/../uploads/stage-files';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    if (is_dir($dir) && is_writable($dir)) {
        $f = bin2hex(random_bytes(6)) . '.' . $ext;
        if (@file_put_contents("$dir/$f", $data) !== false) $chemin = '/crm/uploads/stage-files/' . $f;
    }
    if ($chemin === '' && !upload_data_col('crm_stage_files')) return ['error' => "Ni le dossier d'upload ni la base ne peuvent recevoir le fichier."];
    $label = mb_substr(trim($nom), 0, 200) ?: 'Annexe';
    if ($chemin === '' && !preg_match('/\.' . preg_quote($ext, '/') . '$/i', $label)) $label .= '.' . $ext;
    $lg = stage_file_lang_clean($lang);
    try {
        if ($chemin === '') {
            db()->prepare('INSERT INTO crm_stage_files (stage_idx, name, file_path, mime, data) VALUES (?,?,?,?,?)')
                ->execute([$stageIdx, $label, '', ANNEXE_ETAPE_TYPES[$ext], $data]);
        } else {
            db()->prepare('INSERT INTO crm_stage_files (stage_idx, name, file_path, mime) VALUES (?,?,?,?)')
                ->execute([$stageIdx, $label, $chemin, ANNEXE_ETAPE_TYPES[$ext]]);
        }
        $id = (int) db()->lastInsertId();
        if ($lg !== '' && stage_files_lang_col()) db()->prepare('UPDATE crm_stage_files SET lang = ? WHERE id = ?')->execute([$lg, $id]);
    } catch (Throwable $e) {
        return ['error' => 'Enregistrement en base refusé : ' . $e->getMessage()];
    }
    return ['id' => $id];
}

/**
 * Un document de la bibliothèque (générique, téléversé) à partir d'un contenu :
 * le fichier d'une annexe d'étape qu'on retire de l'étape y est gardé.
 * Renvoie son id, ou null si le dossier des documents refuse l'écriture.
 */
function doc_depuis_contenu(string $nom, string $ext, string $mime, string $data, ?string $user): ?int
{
    $dir = __DIR__ . '/../uploads/documents';
    if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) return null;
    $f = bin2hex(random_bytes(6)) . '.' . strtolower($ext);
    if (@file_put_contents("$dir/$f", $data) === false) return null;
    $label = mb_substr(trim((string) preg_replace('/\.' . preg_quote($ext, '/') . '$/i', '', $nom)), 0, 200) ?: 'Document';
    db()->prepare('INSERT INTO crm_documents (type_id, name, prospect, stage_label, status, body, file_path, mime, source_kind, created_by) VALUES (NULL,?,NULL,NULL,\'genere\',\'\',?,?,\'televerse\',?)')
        ->execute([$label, '/crm/uploads/documents/' . $f, $mime, $user !== null ? mb_substr($user, 0, 160) : null]);
    return (int) db()->lastInsertId();
}

/* ---- Annexes attachées à un modèle de document (ex. annexes d'un DIP) ---- */

/** Crée la table des annexes de modèle si elle manque (auto-migration idempotente). */
function ensure_template_files_table(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        db()->exec('CREATE TABLE IF NOT EXISTS crm_template_files (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            template_id INT UNSIGNED NOT NULL,
            name VARCHAR(200) NOT NULL,
            file_path VARCHAR(255) NOT NULL,
            mime VARCHAR(100) NULL,
            position INT UNSIGNED NOT NULL DEFAULT 0,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_crm_template_files_tpl (template_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    } catch (Throwable $e) { /* déjà créée / droits : sans gravité */ }
}

/**
 * Migration auto-appliquée : table des campagnes marketing + colonnes candidat
 * pour la saisie manuelle, le rattachement campagne et l'audit. Idempotent et
 * silencieux — permet de déployer sans étape manuelle en base (cf. migration
 * 008_manual_candidates_campaigns.sql pour l'équivalent phpMyAdmin).
 */
function ensure_crm_marketing_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        db()->exec('CREATE TABLE IF NOT EXISTS crm_campaigns (
            id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            position    INT UNSIGNED NOT NULL DEFAULT 0,
            name        VARCHAR(160) NOT NULL,
            ctype       VARCHAR(80)  NOT NULL DEFAULT \'\',
            platform    VARCHAR(80)  NOT NULL DEFAULT \'\',
            start_date  DATE NULL,
            end_date    DATE NULL,
            spend       DECIMAL(12,2) NOT NULL DEFAULT 0,
            archived    TINYINT(1) NOT NULL DEFAULT 0,
            created_by  VARCHAR(160) NOT NULL DEFAULT \'\',
            created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_crm_campaigns_pos (position)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    } catch (Throwable $e) { /* déjà créée / droits : sans gravité */ }

    // Localisations de la campagne : une campagne peut viser PLUSIEURS
    // emplacements (magasins) — table de liaison, base de l'analyse géo.
    try {
        $has = (bool) db()->query("SHOW COLUMNS FROM crm_campaigns LIKE 'emplacement_id'")->fetch();
        if (!$has) db()->exec('ALTER TABLE crm_campaigns ADD COLUMN emplacement_id INT UNSIGNED NULL');
        db()->exec('CREATE TABLE IF NOT EXISTS crm_campaign_emplacements (
            campaign_id    INT UNSIGNED NOT NULL,
            emplacement_id INT UNSIGNED NOT NULL,
            PRIMARY KEY (campaign_id, emplacement_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        // Migration douce : l'ancien lien unique rejoint la table de liaison.
        db()->exec('INSERT IGNORE INTO crm_campaign_emplacements (campaign_id, emplacement_id)
                    SELECT id, emplacement_id FROM crm_campaigns WHERE emplacement_id IS NOT NULL');
    } catch (Throwable $e) { /* dégradation propre */ }
    // ID de la campagne Facebook / Instagram (Ads Manager) : c'est par lui
    // qu'un lead Meta retrouve SA campagne, donc son emplacement. L'API de la
    // page franchise pose la même colonne (fl_meta_ensure) : qui passe le
    // premier la crée.
    try {
        $has = (bool) db()->query("SHOW COLUMNS FROM crm_campaigns LIKE 'meta_campaign_id'")->fetch();
        if (!$has) db()->exec('ALTER TABLE crm_campaigns ADD COLUMN meta_campaign_id VARCHAR(40) NULL');
    } catch (Throwable $e) { /* dégradation propre */ }
    campaigns_absorb_ad();
    crm_etape1_accuse_2026_10();
    crm_etape1_objet_2026_10();
    crm_questionnaire_franchise_2026_10();
    crm_questionnaire_photo_2026_10();
    crm_etape1_formulaire_2026_10();
    crm_meta_connexion_2026_10();
    crm_sms_nl_2026_10();
    crm_sms_premier_2026_10();
    crm_dossier_trad_2026_10();
    crm_modeles_trad_2026_10();
    msgs_canal_sms();
    sms_suivi_colonnes(db());

    // Colonnes candidat — ajout guardé (compatible MySQL 8 et MariaDB, qui
    // n'ont pas tous « ADD COLUMN IF NOT EXISTS »).
    $cols = [
        'first_name'  => "ADD COLUMN first_name  VARCHAR(120) NOT NULL DEFAULT ''",
        'last_name'   => "ADD COLUMN last_name   VARCHAR(120) NOT NULL DEFAULT ''",
        'phone'       => "ADD COLUMN phone       VARCHAR(60)  NOT NULL DEFAULT ''",
        'postal_code' => "ADD COLUMN postal_code VARCHAR(12) NOT NULL DEFAULT ''",
        // Localité choisie parmi celles du code postal (fiche, formulaire
        // « Nouveau candidat ») ou ville d'un formulaire Meta. La province ne
        // se stocke pas : elle se déduit du code postal (be_province).
        'localite'    => "ADD COLUMN localite    VARCHAR(80)  NOT NULL DEFAULT ''",
        'lead_status' => "ADD COLUMN lead_status VARCHAR(60)  NOT NULL DEFAULT ''",
        'source'      => "ADD COLUMN source      VARCHAR(120) NOT NULL DEFAULT ''",
        'campaign_id' => 'ADD COLUMN campaign_id INT UNSIGNED NULL',
        'is_manual'   => 'ADD COLUMN is_manual   TINYINT(1) NOT NULL DEFAULT 0',
        'notes_text'  => 'ADD COLUMN notes_text  TEXT NULL',
        'created_by'  => "ADD COLUMN created_by  VARCHAR(160) NOT NULL DEFAULT ''",
        // Arrêt du parcours : étape exacte de l'arrêt + utilisateur ayant clôturé (audit).
        'closed_stage_idx' => 'ADD COLUMN closed_stage_idx INT NULL',
        'closed_by'   => "ADD COLUMN closed_by   VARCHAR(160) NOT NULL DEFAULT ''",
        // Badges de fraîcheur : date de la dernière validation d'étape (NULL = jamais).
        'stage_changed_at' => 'ADD COLUMN stage_changed_at DATETIME NULL',
        // Dernière ARRIVÉE du lead par lui-même (page franchise, formulaire
        // Meta) — à la création, et de nouveau quand un dossier suivi refait une
        // demande. C'est l'heure d'où se compte « Nouveau lead à appeler »
        // (Accueil) : jamais écrite par le navigateur.
        'lead_at'     => 'ADD COLUMN lead_at DATETIME NULL',
        // Profil : sexe + tranche d'âge (badges de la fiche candidat).
        'gender'      => "ADD COLUMN gender      VARCHAR(10) NOT NULL DEFAULT ''",
        'age_bracket' => "ADD COLUMN age_bracket VARCHAR(10) NOT NULL DEFAULT ''",
        // Priorité commerciale A/B/C/D choisie à l'encodage (vide = non classé).
        'priority'    => "ADD COLUMN priority    VARCHAR(1)  NOT NULL DEFAULT ''",
        // Emplacement visé — le VRAI lien, par identifiant. `zone` reste en place
        // (libellé affiché, historique) mais ne peut pas servir de clé : trois
        // orthographes d'une même ville y sont trois emplacements différents.
        // Un candidat ne vise qu'un emplacement : une colonne suffit, pas de pivot.
        'opp_id'      => 'ADD COLUMN opp_id      INT UNSIGNED NULL',
        // Langue du candidat : fr (défaut) · nl · en. TOUT ce qu'on lui envoie
        // part dans cette langue (lib/traduction.php). Posée par la page
        // franchise, l'espace candidat ou la fiche.
        'lang'        => "ADD COLUMN lang        CHAR(2)     NOT NULL DEFAULT 'fr'",
        // La feuille du parcours : date de validation de chaque étape (JSON
        // {idx: date}) et cases cochées à la main ({idx: {clé: {at, par…}}}).
        // « Nouveau » retiré d'un bloc (client, oct. 2026) : une fiche dont
        // l'arrivée est antérieure à cette date ne porte plus le badge abricot.
        // Serveur seul : jamais dans write_state, donc jamais effacée.
        'nouveau_retire' => 'ADD COLUMN nouveau_retire DATETIME NULL',
        'stage_dates' => 'ADD COLUMN stage_dates TEXT NULL',
        'jalons_etat' => 'ADD COLUMN jalons_etat MEDIUMTEXT NULL',
        // Formule choisie pour devenir franchisé (client, oct. 2026) : 1 « J'ai
        // l'apport et le crédit » · 2 « Pas d'apport, mais je prends le crédit »
        // · 3 « Je n'ai rien » (locataire-gérant). NULL = pas encore choisie.
        'formule'     => 'ADD COLUMN formule TINYINT UNSIGNED NULL',
        // Désinscrit des newsletters (lien du pied de chaque lettre) : serveur
        // seul, jamais dans write_state ; l'envoi d'une newsletter l'écarte.
        'nl_stop'     => 'ADD COLUMN nl_stop DATETIME NULL',
        // Liste de diffusion des newsletters (client, oct. 2026 : « un toggle
        // envoyer / ne pas envoyer, ou carrément effacer de la liste ») : NULL =
        // reçoit, 'non' = ne reçoit pas, 'retire' = retiré de la liste. Choix de
        // l'équipe (le désabonnement, lui, est `nl_stop`) — serveur seul.
        'nl_choix'    => 'ADD COLUMN nl_choix VARCHAR(10) NULL',
        // Réactivé par le bouton « Je suis intéressé(e) » d'une newsletter
        // (client, oct. 2026 : « un CTA rapide qui réactive le lead en le
        // remettant en nouveau ») : la date et ce qui l'intéresse (« Formule 2 ·
        // Tubize »). Serveur seul, jamais dans write_state ; le CRM en déduit
        // « Nouveau », « À appeler » et le groupe « Intéressés » des Nouveaux.
        'reactive_at'    => 'ADD COLUMN reactive_at DATETIME NULL',
        'reactive_motif' => 'ADD COLUMN reactive_motif VARCHAR(190) NULL',
    ];
    foreach ($cols as $name => $ddl) {
        try {
            $has = db()->query("SHOW COLUMNS FROM crm_candidates LIKE " . db()->quote($name))->fetch();
            if (!$has) db()->exec("ALTER TABLE crm_candidates $ddl");
        } catch (Throwable $e) { /* colonne déjà là / droits : sans gravité */ }
    }
    try { db()->exec('CREATE INDEX idx_cand_opp ON crm_candidates (opp_id)'); }
    catch (Throwable $e) { /* index déjà présent */ }
}

/* ---- Rattachement candidat → emplacement ----------------------------------
 * `crm_candidates.zone` est du texte libre : « Namur », « namur » et
 * « Namur  — Centre » y désignent le même endroit sans que la base le sache.
 * Tant que le lien n'est pas un identifiant, « qui travaille sur Namur ? »
 * ne peut pas répondre juste — il manquera toujours quelqu'un.
 *
 * La reprise ne devine RIEN en silence : elle classe chaque fiche en
 * « rattachée / ambiguë / sans correspondance » et n'écrit que les certaines.
 * Les autres reviennent au métier, qui seul peut trancher. */

/** Clé de comparaison : minuscules, sans accents, sans ponctuation, espaces réduits. */
function zone_key(string $s): string
{
    $s = mb_strtolower(trim($s), 'UTF-8');
    $from = ['à','á','â','ä','ã','å','ç','è','é','ê','ë','ì','í','î','ï','ñ','ò','ó','ô','ö','õ','ù','ú','û','ü','ý','ÿ'];
    $to   = ['a','a','a','a','a','a','c','e','e','e','e','i','i','i','i','n','o','o','o','o','o','u','u','u','u','y','y'];
    $s = str_replace($from, $to, $s);
    $s = preg_replace('/[^a-z0-9]+/', ' ', $s) ?? $s;
    return trim(preg_replace('/\s+/', ' ', $s) ?? $s);
}

/** Index des emplacements, prêt à comparer : par libellé, par ville, par code postal. */
function opp_index(): array
{
    $parNom = $parVille = $parCp = $libelle = [];
    // Best-effort : le rattachement est un CONFORT, jamais une condition. Sans
    // cette garde, une table d'emplacements absente ou illisible faisait
    // échouer la création d'un candidat — qui n'en dépendait pas avant.
    try {
        opp_ensure_market_columns();
        $opps = db()->query('SELECT id, city, spot, postal_code FROM cd_opportunities')->fetchAll();
    } catch (Throwable $e) {
        return ['nom' => [], 'ville' => [], 'cp' => [], 'libelle' => []];
    }
    foreach ($opps as $o) {
        $id = (int) $o['id'];
        $nom = trim((string) $o['spot']) !== '' ? $o['city'] . ' — ' . $o['spot'] : (string) $o['city'];
        $libelle[$id] = $nom;
        $parNom[zone_key($nom)][] = $id;
        $parVille[zone_key((string) $o['city'])][] = $id;
        $cp = trim((string) ($o['postal_code'] ?? ''));
        if ($cp !== '') $parCp[$cp][] = $id;
    }
    return ['nom' => $parNom, 'ville' => $parVille, 'cp' => $parCp, 'libelle' => $libelle];
}

/**
 * Les emplacements possibles pour une localisation écrite à la main.
 *
 * Trois règles, de la plus sûre à la plus large ; on s'arrête à la première qui
 * donne UNE seule réponse. Plusieurs réponses = ambigu, et ce n'est pas à nous
 * de trancher.
 *
 * @return array{0:list<int>,1:string} les identifiants trouvés et la règle utilisée
 */
function opp_match_zone(string $zone, array $idx): array
{
    $k = zone_key($zone);
    if ($k === '') return [[], 'aucune'];
    $cand = $idx['nom'][$k] ?? [];
    if (count($cand) === 1) return [$cand, 'libellé exact'];
    if (preg_match('/\b(\d{4})\b/', $zone, $m)) {
        $parCp = $idx['cp'][$m[1]] ?? [];
        if (count($parCp) === 1) return [$parCp, 'code postal'];
        if ($parCp) $cand = $parCp;
    }
    $ville = $idx['ville'][$k] ?? [];
    if (count($ville) === 1) return [$ville, 'ville seule'];
    return [$cand ?: $ville, $cand ? 'libellé exact' : 'ville seule'];
}

/** L'emplacement d'une localisation, SEULEMENT s'il est certain (sinon null). */
function opp_id_for_zone(string $zone, ?array $idx = null): ?int
{
    [$ids] = opp_match_zone($zone, $idx ?? opp_index());
    return count($ids) === 1 ? $ids[0] : null;
}

/**
 * Effacement RGPD d'UN candidat (« Effacer ce candidat », fiche → Profil,
 * administrateur). Le CRM ne supprimait rien : write_state ne retire jamais
 * une fiche, et les données d'une personne vivent dans une vingtaine de tables
 * reliées par id, par NOM (messages, rappels, rendez-vous…) ou par E-MAIL
 * (questionnaires, espace candidat, page franchise). La page de
 * confidentialité promet l'effacement sous 30 jours : c'est ce geste.
 *
 * $appliquer = false → simulation (compteurs, blocages, ce qui reste manuel),
 * rien n'est écrit. Même modèle que /candidates/link-opps.
 *
 * Règles :
 *  · une fiche retenue pour un emplacement bloque tout (« Libérer » d'abord) ;
 *  · un NOM porté aussi par une autre fiche n'efface rien de ce qui n'est
 *    rattaché qu'au nom (rappels, rendez-vous, documents…) : c'est dit ;
 *  · pierres tombales là où un importeur recréerait la donnée : la ligne
 *    fl_meta_leads passe au statut terminal « efface » (sinon le rattrapage
 *    Meta réimporte le lead) et les e-mails relevés par IMAP sont vidés mais
 *    gardés (sinon la relève des 30 derniers jours les réimporte) ;
 *  · tout se fait dans UNE transaction qui verrouille puis avance state_rev :
 *    un onglet CRM resté ouvert reçoit 409 au lieu de ressusciter la fiche
 *    (write_state ré-insère une fiche absente de la base) ;
 *  · le journal d'audit est pseudonymisé, et une ligne sans donnée
 *    personnelle garde la trace de l'effacement.
 */
function candidat_effacement(string $email, string $nom, bool $appliquer): array
{
    $pdo = db();
    $email = strtolower(trim($email));
    $nom = trim($nom);
    $colonnes = [];
    $aCol = function (string $t, string $c) use ($pdo, &$colonnes): bool {
        $k = "$t.$c";
        if (!array_key_exists($k, $colonnes)) {
            try { $colonnes[$k] = (bool) $pdo->query("SHOW COLUMNS FROM `$t` LIKE " . $pdo->quote($c))->fetch(); }
            catch (Throwable $e) { $colonnes[$k] = false; }
        }
        return $colonnes[$k];
    };
    $in = fn (array $v): string => implode(',', array_fill(0, max(1, count($v)), '?'));

    // 1. Qui : la fiche (par e-mail, à défaut par nom), son compte portail.
    try {
        if ($email !== '') {
            $st = $pdo->prepare('SELECT id, name, email FROM crm_candidates WHERE LOWER(TRIM(email)) = ?');
            $st->execute([$email]);
        } else {
            $st = $pdo->prepare("SELECT id, name, email FROM crm_candidates WHERE name = ? AND (email IS NULL OR TRIM(email) = '')");
            $st->execute([$nom]);
        }
        $fiches = $st->fetchAll();
    } catch (Throwable $e) { $fiches = []; }
    if (!$fiches) return ['ok' => false, 'error' => 'not_found', 'message' => 'Fiche introuvable : rien à effacer.'];
    $ids = array_map(fn ($f) => (int) $f['id'], $fiches);
    $noms = []; $emails = $email !== '' ? [$email] : [];
    foreach ($fiches as $f) {
        if (trim((string) $f['name']) !== '') $noms[trim((string) $f['name'])] = true;
        $e = strtolower(trim((string) ($f['email'] ?? '')));
        if ($e !== '') $emails[] = $e;
    }
    $emails = array_values(array_unique($emails));
    $pids = [];
    if ($emails) {
        try {
            $st = $pdo->prepare('SELECT id, first_name, last_name FROM cd_candidates WHERE LOWER(TRIM(email)) IN (' . $in($emails) . ')');
            $st->execute($emails);
            foreach ($st->fetchAll() as $c) {
                $pids[] = (int) $c['id'];
                $n = trim(((string) $c['first_name']) . ' ' . ((string) $c['last_name']));
                if ($n !== '') $noms[$n] = true;
            }
        } catch (Throwable $e) { /* pas d'espace candidat */ }
    }
    $noms = array_keys($noms);
    // Un nom porté aussi par une AUTRE fiche ne désigne pas que ce candidat.
    $nomsSurs = []; $partages = [];
    foreach ($noms as $n) {
        $st = $pdo->prepare('SELECT COUNT(*) FROM crm_candidates WHERE name = ? AND id NOT IN (' . $in($ids) . ')');
        $st->execute(array_merge([$n], $ids));
        if ((int) $st->fetchColumn() > 0) $partages[] = $n; else $nomsSurs[] = $n;
    }
    $cles = array_merge($nomsSurs, $emails);

    // 2. Blocage : un emplacement attribué à ce candidat.
    $blocages = [];
    if ($aCol('cd_opportunities', 'assigned_candidate_id')) {
        $st = $pdo->prepare('SELECT id, city, spot FROM cd_opportunities WHERE assigned_candidate_id IN (' . $in($ids) . ')');
        $st->execute($ids);
        foreach ($st->fetchAll() as $o) {
            $lieu = trim(trim((string) $o['city']) . ' — ' . trim((string) ($o['spot'] ?? '')), ' —');
            $blocages[] = "Ce candidat est retenu pour « $lieu » : libérez d'abord l'emplacement (Emplacements → « Libérer »), puis effacez.";
        }
    }

    // 3. Ce qui part. Chaque entrée : libellé, table, condition, paramètres,
    //    action (delete · redact = pierre tombale · null = colonne vidée).
    $plan = [];
    $ajoute = function (string $libelle, string $table, string $where, array $params, string $action = 'delete', string $set = '') use (&$plan) {
        if ($params === [] && strpos($where, '?') !== false) return;
        $plan[] = compact('libelle', 'table', 'where', 'params', 'action', 'set');
    };
    $idsIn = $in($ids);
    $ajoute('Fiche du candidat', 'crm_candidates', "id IN ($idsIn)", $ids);
    $ajoute('Notes du fil', 'crm_notes', "candidate_id IN ($idsIn)", $ids);
    $ajoute("Pièces des étapes", 'crm_candidate_docs', "candidate_id IN ($idsIn)", $ids);
    $ajoute('Photo du candidat', 'crm_cand_photos', "cand_id IN ($idsIn)", $ids);
    if ($nomsSurs) {
        $nIn = $in($nomsSurs);
        $ajoute('Documents', 'crm_documents', "prospect IN ($nIn)", $nomsSurs);
        $ajoute('Valeurs du DIP et du contrat', 'crm_doc_valeurs', "prospect IN ($nIn)", $nomsSurs);
        $ajoute('Rappels', 'crm_reminders', "candidate IN ($nIn)", $nomsSurs);
        $ajoute('Rendez-vous', 'crm_appointments', "prospect IN ($nIn)", $nomsSurs);
        $ajoute('Immersion (évaluations)', 'crm_immersion_evals', "day_id IN (SELECT id FROM crm_immersion_days WHERE candidate IN ($nIn))", $nomsSurs);
        $ajoute('Immersion (journées)', 'crm_immersion_days', "candidate IN ($nIn)", $nomsSurs);
        $ajoute('Suivi automatique', 'crm_followup_logs', "candidate IN ($nIn)", $nomsSurs);
    }
    // Messages : au nom (sûr) ou à l'adresse. Les e-mails relevés par IMAP
    // (ext_uid) restent, vidés : c'est leur ext_uid qui empêche la relève de
    // les réimporter.
    $condMsg = []; $pMsg = [];
    if ($nomsSurs) { $condMsg[] = 'prospect IN (' . $in($nomsSurs) . ')'; $pMsg = array_merge($pMsg, $nomsSurs); }
    foreach ($emails as $e) {
        foreach (['to_addr', 'from_addr', 'cc_addr'] as $c) {
            if ($c === 'cc_addr' && !$aCol('crm_messages', 'cc_addr')) continue;
            $condMsg[] = "LOWER($c) LIKE ?"; $pMsg[] = '%' . $e . '%';
        }
    }
    if ($condMsg) {
        $w = '(' . implode(' OR ', $condMsg) . ')';
        $avecUid = $aCol('crm_messages', 'ext_uid');
        $ajoute('Messages, e-mails et SMS', 'crm_messages', $w . ($avecUid ? " AND (ext_uid IS NULL OR ext_uid = '')" : ''), $pMsg);
        if ($avecUid) {
            $ajoute('E-mails reçus (vidés, gardés contre la réimportation)', 'crm_messages', $w . " AND ext_uid IS NOT NULL AND ext_uid <> ''", $pMsg, 'redact',
                "prospect = NULL, subject = '[effacé — RGPD]', body = '', to_addr = NULL, from_addr = NULL"
                . ($aCol('crm_messages', 'cc_addr') ? ', cc_addr = NULL' : '') . ($aCol('crm_messages', 'hidden') ? ', hidden = 1' : ''));
        }
    }
    if ($emails) {
        $eIn = $in($emails);
        $ajoute('Réponses aux questionnaires', 'crm_form_answers', "LOWER(TRIM(email)) IN ($eIn)", $emails);
        $ajoute('Photo du candidat (reçue à son adresse)', 'crm_cand_photos', "cand_id IS NULL AND LOWER(TRIM(email)) IN ($eIn)", $emails);
        $ajoute('Liens de questionnaire', 'crm_form_tokens', "LOWER(TRIM(email)) IN ($eIn)", $emails);
        $ajoute('Questionnaires en attente de score', 'crm_form_score_queue', "LOWER(TRIM(email)) IN ($eIn)", $emails);
        $ajoute('Conversation de l\'espace candidat', 'crm_chat_messages', "LOWER(TRIM(chat_email)) IN ($eIn)", $emails);
        $ajoute('Demandes de la page franchise', 'fl_leads', "LOWER(TRIM(email)) IN ($eIn)", $emails);
        $ajoute('Journal des leads Facebook (gardé contre la réimportation)', 'fl_meta_leads', "LOWER(TRIM(email)) IN ($eIn) AND status <> 'efface'", $emails, 'redact',
            "status = 'efface', name = NULL, email = NULL, error = NULL" . ($aCol('fl_meta_leads', 'phone') ? ', phone = NULL' : '')
            . ($aCol('fl_meta_leads', 'reponses') ? ', reponses = NULL' : '')
            . ($aCol('fl_meta_leads', 'brut') ? ', brut = NULL' : ''));
    }
    if ($pids) {
        $pIn = $in($pids);
        foreach (['cd_candidate_steps', 'cd_candidate_badges', 'cd_video_progress', 'cd_appointments', 'cd_applications', 'cd_password_resets'] as $t) {
            $ajoute('Espace candidat (' . str_replace(['cd_candidate_', 'cd_'], '', $t) . ')', $t, "candidate_id IN ($pIn)", $pids);
        }
        $ajoute('Compte de l\'espace candidat', 'cd_candidates', "id IN ($pIn)", $pids);
    }
    if ($cles && $aCol('cd_agenda_slots', 'booked_by')) {
        // Le créneau reste pris (il n'est pas proposé à nouveau) ; seul le nom part.
        $ajoute('Créneaux réservés (nom retiré)', 'cd_agenda_slots', 'booked_by IN (' . $in($cles) . ')', $cles, 'redact', "booked_by = ''");
    }
    if ($cles) {
        $ajoute("Journal d'activité (pseudonymisé)", 'crm_audit_log', 'entity_ref IN (' . $in($cles) . ')', $cles, 'redact', "entity_ref = 'candidat effacé', detail = NULL");
    }
    foreach ($emails as $e) {
        // Lignes d'une autre entité qui citent son adresse (les siennes sont déjà ci-dessus).
        $ajoute("Journal d'activité (pseudonymisé)", 'crm_audit_log', "detail LIKE ? AND entity_ref <> 'candidat effacé'"
            . ($cles ? ' AND entity_ref NOT IN (' . $in($cles) . ')' : ''), array_merge(['%' . $e . '%'], $cles), 'redact', 'detail = NULL');
    }

    // Comptage (simulation) — une table absente compte 0.
    $compte = [];
    foreach ($plan as $i => $op) {
        try {
            $st = $pdo->prepare("SELECT COUNT(*) FROM `{$op['table']}` WHERE {$op['where']}");
            $st->execute($op['params']);
            $plan[$i]['n'] = (int) $st->fetchColumn();
        } catch (Throwable $e) { $plan[$i]['n'] = 0; $plan[$i]['absente'] = true; }
    }
    $couleurs = json_decode((string) (setting('appt_colors') ?? ''), true);
    $nCouleurs = is_array($couleurs) ? count(array_intersect(array_keys($couleurs), $nomsSurs)) : 0;
    $resume = [];
    foreach ($plan as $op) {
        if ($op['n'] <= 0) continue;
        $resume[$op['libelle']] = ($resume[$op['libelle']] ?? 0) + $op['n'];
    }
    if ($nCouleurs) $resume['Couleur d\'agenda'] = $nCouleurs;

    $manuel = [
        "Boîte e-mail de l'équipe : notifications « Lead … », éléments envoyés et reçus de ce candidat, et la copie cachée des e-mails envoyés.",
        'SMSAPI : historique des SMS envoyés à ce candidat (panneau SMSAPI).',
        "DocuSign : enveloppes envoyées à ce candidat, s'il y en a.",
        "Meta : le prospect dans l'Espace Prospects de la Page, s'il venait d'un formulaire Facebook / Instagram.",
        'Confirmer l’effacement au demandeur par e-mail (30 jours maximum).',
    ];
    foreach ($partages as $n) {
        $manuel[] = "« $n » est aussi le nom d'une autre fiche : ce qui n'était rattaché qu'à ce nom (rappels, rendez-vous, documents, messages sans adresse) n'a pas été effacé — à vérifier à la main.";
    }
    $qui = ['nom' => (string) $fiches[0]['name'], 'email' => $email !== '' ? $email : (string) ($fiches[0]['email'] ?? ''), 'fiches' => count($ids)];
    if (!$appliquer || $blocages) {
        return ['ok' => !$blocages, 'applique' => false, 'candidat' => $qui, 'blocages' => $blocages,
            'efface' => $resume, 'manuel' => $manuel, 'error' => $blocages ? 'blocked' : null];
    }

    // 4. Écriture : rendez-vous Google et fichiers repérés AVANT, traités APRÈS
    //    le commit (une transaction annulée ne doit rien avoir détruit dehors).
    $evenements = []; $fichiers = [];
    if ($nomsSurs) {
        try {
            $st = $pdo->prepare('SELECT * FROM crm_appointments WHERE prospect IN (' . $in($nomsSurs) . ')');
            $st->execute($nomsSurs);
            foreach ($st->fetchAll() as $a) {
                if (!empty($a['gcal_event_id'])) $evenements[] = [(string) $a['gcal_event_id'], null];
                if (!empty($a['gcal_event_id_2']) && setting('google_calendar_id_2')) $evenements[] = [(string) $a['gcal_event_id_2'], (string) setting('google_calendar_id_2')];
            }
        } catch (Throwable $e) { /* pas d'agenda */ }
        try {
            $st = $pdo->prepare("SELECT file_path FROM crm_documents WHERE prospect IN (" . $in($nomsSurs) . ") AND file_path IS NOT NULL AND file_path <> ''");
            $st->execute($nomsSurs);
            foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $fp) $fichiers[] = __DIR__ . '/../uploads/documents/' . basename((string) $fp);
        } catch (Throwable $e) { /* pas de documents */ }
    }
    // Pierre tombale des adresses (empreinte, pas l'adresse) : un import
    // silencieux de leads Meta (historique, fichier) ne recrée jamais la
    // personne (fl_efface, API franchise). Table créée hors transaction
    // (un CREATE la validerait).
    try { $pdo->exec('CREATE TABLE IF NOT EXISTS crm_erased (email_sha CHAR(64) NOT NULL PRIMARY KEY, erased_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'); }
    catch (Throwable $e) { error_log('crm_erased: ' . $e->getMessage()); }
    $pdo->beginTransaction();
    try {
        // Verrou de la révision AVANT d'effacer : un write_state concurrent
        // attend, puis voit la nouvelle révision et refuse (409).
        $pdo->exec("INSERT IGNORE INTO crm_settings (skey, svalue) VALUES ('state_rev', '0')");
        $lock = $pdo->prepare('SELECT svalue FROM crm_settings WHERE skey = ? FOR UPDATE');
        $lock->execute(['state_rev']);
        $rev = (int) ($lock->fetchColumn() ?: 0);
        foreach ($plan as $op) {
            if (!empty($op['absente']) || $op['n'] <= 0) continue;
            $sql = $op['action'] === 'redact'
                ? "UPDATE `{$op['table']}` SET {$op['set']} WHERE {$op['where']}"
                : "DELETE FROM `{$op['table']}` WHERE {$op['where']}";
            $pdo->prepare($sql)->execute($op['params']);
        }
        if ($nCouleurs) {
            foreach ($nomsSurs as $n) unset($couleurs[$n]);
            $pdo->prepare('UPDATE crm_settings SET svalue = ? WHERE skey = ?')->execute([json_encode($couleurs, JSON_UNESCAPED_UNICODE), 'appt_colors']);
        }
        foreach ($emails as $em) {
            try { $pdo->prepare('INSERT IGNORE INTO crm_erased (email_sha, erased_at) VALUES (?, NOW())')->execute([hash('sha256', strtolower(trim((string) $em)))]); }
            catch (Throwable $e) { error_log('crm_erased: ' . $e->getMessage()); }
        }
        $rev++;
        $pdo->prepare('UPDATE crm_settings SET svalue = ? WHERE skey = ?')->execute([(string) $rev, 'state_rev']);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        error_log('effacement RGPD : ' . $e->getMessage());
        return ['ok' => false, 'applique' => false, 'error' => 'server_error', 'message' => "L'effacement a échoué ; rien n'a été modifié."];
    }
    foreach ($evenements as [$eid, $cal]) { try { gcal_delete($eid, $cal); } catch (Throwable $e) { /* best-effort */ } }
    foreach ($fichiers as $f) { if (is_file($f)) @unlink($f); }
    // Les listes d'envoi des newsletters gardaient son adresse.
    foreach ($emails as $e) nl_effacer_adresse($pdo, (string) $e);
    // Les événements « ⏰ rappels » du jour listaient son nom : on les réécrit.
    if (!empty($resume['Rappels'])) { try { reminders_gcal_sync(); } catch (Throwable $e) { /* best-effort */ } }
    // Trace sans donnée personnelle.
    audit_log('candidate_erased', 'candidate', 'candidat effacé', ['elements' => array_sum($resume), 'categories' => count($resume)]);
    return ['ok' => true, 'applique' => true, 'candidat' => $qui, 'blocages' => [], 'efface' => $resume, 'manuel' => $manuel, 'rev' => $rev];
}

/**
 * Rattache les candidats à leur emplacement.
 *
 * @param bool $apply false = simulation (rien n'est écrit), true = on écrit.
 * @return array{lies:list<array>,ambigus:list<array>,orphelins:list<array>,deja:int}
 */
function candidates_link_opps(bool $apply): array
{
    ensure_crm_marketing_schema();
    $idx = opp_index();
    $libelle = $idx['libelle'];

    $rows = db()->query('SELECT id, name, zone, opp_id FROM crm_candidates ORDER BY id')->fetchAll();
    $lies = $ambigus = $orphelins = [];
    $deja = 0;
    $maj = db()->prepare('UPDATE crm_candidates SET opp_id = ? WHERE id = ?');

    foreach ($rows as $r) {
        if ($r['opp_id'] !== null) { $deja++; continue; }
        $zone = trim((string) $r['zone']);
        $fiche = ['id' => (int) $r['id'], 'nom' => (string) $r['name'], 'zone' => $zone];
        if ($zone === '') { $orphelins[] = $fiche + ['raison' => 'aucune localisation saisie']; continue; }

        [$cand, $regle] = opp_match_zone($zone, $idx);

        if (count($cand) === 1) {
            $oid = $cand[0];
            $lies[] = $fiche + ['oppId' => $oid, 'emplacement' => $libelle[$oid], 'regle' => $regle];
            if ($apply) $maj->execute([$oid, (int) $r['id']]);
        } elseif (count($cand) > 1) {
            $ambigus[] = $fiche + ['choix' => array_map(fn ($i) => ['oppId' => $i, 'emplacement' => $libelle[$i]], $cand)];
        } else {
            $orphelins[] = $fiche + ['raison' => 'aucun emplacement ne correspond'];
        }
    }
    return ['lies' => $lies, 'ambigus' => $ambigus, 'orphelins' => $orphelins, 'deja' => $deja];
}

/* ---- Priorité commerciale A/B/C/D + rappel interne -------------------------
 * Le consultant classe le candidat à l'encodage. Chaque priorité porte son
 * libellé, sa plage de score (qui la définit), l'action recommandée affichée
 * dans l'infobulle (i), et le délai du rappel interne créé dans la foulée.
 * Source unique : le navigateur lit ces valeurs via GET /priorities, il n'en
 * code aucune en dur. */
/** Libellé lisible d'un délai — dérivé, jamais saisi (il suivrait mal la valeur). */
function priority_delay_label(array $t): string
{
    $n = max(0, (int) $t['amount']);
    if (($t['unit'] ?? 'days') === 'hours') return $n . ' h';
    return $n . ' jour' . ($n > 1 ? 's' : '') . (!empty($t['business']) ? ' ouvré' . ($n > 1 ? 's' : '') : '');
}

function priority_tiers(bool $withOverrides = true): array
{
    // Socle : ce que le métier peut ajuster vit dans crm_settings.priority_tiers,
    // le reste (code, plage de score, nature du délai) reste structurel.
    $base = [
        ['code' => 'A', 'label' => 'Chaud', 'minScore' => 70, 'range' => 'Score ≥ 70',
         'action' => "Appel du franchiseur sous 48 h + envoi du dossier de candidature.",
         'amount' => 48, 'unit' => 'hours', 'business' => true, 'repeat' => false,
         'documentId' => 0, 'formId' => 0, 'mailTrigger' => 'rappel',
         'mailSubject' => "Votre candidature L'Atelier By — le dossier à compléter",
         'mailBody' => "Bonjour {prenom},\n\nMerci de l'intérêt que vous portez à L'Atelier By. Votre projet retient toute notre attention, et nous souhaitons avancer avec vous sans tarder.\n\nVous trouverez en pièce jointe le dossier de candidature. Prenez le temps de le compléter : il nous permettra de préparer notre échange et d'étudier concrètement une implantation sur {zone}.\n\nJe vous appelle dans les deux jours ouvrés pour en parler de vive voix.\n\nVous pouvez suivre votre candidature à tout moment sur votre espace : {portail}\n\nÀ très vite,\nL'équipe L'Atelier By"],
        ['code' => 'B', 'label' => 'Tiède', 'minScore' => 50, 'range' => 'Score 50 – 69',
         'action' => "Appel sous 5 jours : qualifier budget, apport et timing.",
         'amount' => 5, 'unit' => 'days', 'business' => true, 'repeat' => false,
         'documentId' => 0, 'formId' => 0, 'mailTrigger' => 'rappel', 'mailSubject' => '', 'mailBody' => ''],
        ['code' => 'C', 'label' => 'À nourrir', 'minScore' => 30, 'range' => 'Score 30 – 49',
         'action' => "Séquence e-mail + invitation à la réunion d'information.",
         'amount' => 15, 'unit' => 'days', 'business' => false, 'repeat' => true,
         'documentId' => 0, 'formId' => 0, 'mailTrigger' => 'classement',
         'mailSubject' => "L'Atelier By — notre brochure, {prenom}",
         'mailBody' => "Bonjour {prenom},\n\nMerci d'avoir pris contact avec L'Atelier By. Pour que vous puissiez découvrir le réseau à votre rythme, vous trouverez notre brochure en pièce jointe : le concept, l'accompagnement, l'investissement et les chiffres du réseau.\n\nNous organisons régulièrement des réunions d'information — un format court pour poser vos questions et rencontrer l'équipe, sans engagement de votre part. Dites-nous simplement si vous souhaitez y être convié.\n\nVotre espace candidat reste ouvert : {portail}\n\nBien à vous,\nL'équipe L'Atelier By"],
        ['code' => 'D', 'label' => 'Froid', 'minScore' => 0, 'range' => 'Score 0 – 29',
         'action' => "Newsletter, relance à 3 mois.",
         'amount' => 30, 'unit' => 'days', 'business' => false, 'repeat' => true,
         'documentId' => 0, 'formId' => 0, 'mailTrigger' => 'classement',
         'mailSubject' => "L'Atelier By — pour garder le lien",
         'mailBody' => "Bonjour {prenom},\n\nVous nous avez contactés au sujet d'une franchise L'Atelier By, et nous vous en remercions. Un projet de cette nature demande du temps : rien ne presse.\n\nVous trouverez notre brochure en pièce jointe, à consulter quand vous le souhaitez. Nous continuerons à vous adresser nos actualités — nouvelles ouvertures, emplacements disponibles, témoignages de franchisés.\n\nNous reprendrons contact avec vous dans quelques semaines. D'ici là, votre espace reste accessible : {portail}\n\nBien à vous,\nL'équipe L'Atelier By"],
    ];
    $ov = $withOverrides && ($raw = setting('priority_tiers')) ? json_decode($raw, true) : null;
    if (is_array($ov)) {
        foreach ($base as $i => $t) {
            $o = $ov[$t['code']] ?? null;
            if (!is_array($o)) continue;
            // Libellé et action : une valeur vide retombe sur le socle (on ne
            // veut pas d'une priorité sans nom). Objet et corps, eux, peuvent
            // être vidés — c'est ainsi qu'on désactive l'e-mail d'une priorité.
            foreach (['label', 'action'] as $k) {
                if (isset($o[$k]) && trim((string) $o[$k]) !== '') $base[$i][$k] = (string) $o[$k];
            }
            foreach (['mailSubject', 'mailBody'] as $k) {
                if (array_key_exists($k, $o)) $base[$i][$k] = (string) $o[$k];
            }
            if (isset($o['mailTrigger']) && in_array($o['mailTrigger'], ['classement', 'rappel'], true)) $base[$i]['mailTrigger'] = (string) $o['mailTrigger'];
            if (array_key_exists('repeat', $o)) $base[$i]['repeat'] = !empty($o['repeat']);
            if (isset($o['amount'])) $base[$i]['amount'] = max(0, (int) $o['amount']);
            if (isset($o['documentId'])) $base[$i]['documentId'] = max(0, (int) $o['documentId']);
            if (isset($o['formId'])) $base[$i]['formId'] = max(0, (int) $o['formId']);
        }
    }
    foreach ($base as $i => $t) $base[$i]['delayLabel'] = priority_delay_label($t);
    return $base;
}
function priority_tier(string $code): ?array
{
    foreach (priority_tiers() as $t) if ($t['code'] === $code) return $t;
    return null;
}

/** Jours fériés belges d'une année (fixes + mobiles calés sur Pâques). */
function be_holidays(int $year): array
{
    // Algorithme grégorien anonyme : évite la dépendance à l'extension calendar.
    $a = $year % 19; $b = intdiv($year, 100); $c = $year % 100;
    $d = intdiv($b, 4); $e = $b % 4; $f = intdiv($b + 8, 25); $g = intdiv($b - $f + 1, 3);
    $h = (19 * $a + $b - $d - $g + 15) % 30; $i = intdiv($c, 4); $k = $c % 4;
    $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7; $m = intdiv($a + 11 * $h + 22 * $l, 451);
    $month = intdiv($h + $l - 7 * $m + 114, 31); $day = (($h + $l - 7 * $m + 114) % 31) + 1;
    $easter = new DateTime(sprintf('%04d-%02d-%02d', $year, $month, $day), new DateTimeZone('Europe/Brussels'));
    $off = function (int $n) use ($easter): string {
        $d = clone $easter; $d->modify("+$n day"); return $d->format('Y-m-d');
    };
    return [
        "$year-01-01", $off(1), "$year-05-01", $off(39), $off(50),
        "$year-07-21", "$year-08-15", "$year-11-01", "$year-11-11", "$year-12-25",
    ];
}

/** Le créneau ouvré suivant : lun-ven, 9 h-18 h, hors fériés belges. */
function next_business_slot(DateTime $d): DateTime
{
    $out = clone $d;
    for ($guard = 0; $guard < 400; $guard++) {
        $dow = (int) $out->format('N');                       // 1 = lundi … 7 = dimanche
        $isHoliday = in_array($out->format('Y-m-d'), be_holidays((int) $out->format('Y')), true);
        if ($dow >= 6 || $isHoliday) {                        // week-end ou férié → lendemain 9 h
            $out->modify('+1 day')->setTime(9, 0);
            continue;
        }
        $h = (int) $out->format('G');
        if ($h < 9)  { $out->setTime(9, 0); continue; }
        if ($h >= 18) { $out->modify('+1 day')->setTime(9, 0); continue; }
        return $out;
    }
    return $out;
}

/** Échéance d'un rappel à partir d'une priorité — délai ouvré ou calendaire. */
function priority_due_at(string $code, ?DateTime $from = null): ?DateTime
{
    $t = priority_tier($code);
    if (!$t) return null;
    $d = $from ? clone $from : new DateTime('now', new DateTimeZone('Europe/Brussels'));
    if ($t['unit'] === 'hours' && $t['business']) {
        // 48 h ouvrées = 48 h d'horloge, puis on retombe dans la fenêtre ouvrée.
        $d->modify('+' . (int) $t['amount'] . ' hour');
    } elseif ($t['business']) {
        $left = (int) $t['amount'];
        while ($left > 0) {
            $d->modify('+1 day');
            $dow = (int) $d->format('N');
            if ($dow < 6 && !in_array($d->format('Y-m-d'), be_holidays((int) $d->format('Y')), true)) $left--;
        }
    } else {
        $d->modify('+' . (int) $t['amount'] . ' day');
    }
    return next_business_slot($d);
}

/** Rappels internes à l'équipe — aucun envoi au candidat. */
/**
 * Créneaux de rendez-vous proposés au candidat.
 *
 * La table existait, mais uniquement peuplée par le script d'installation :
 * aucun écran ne permettait d'ouvrir un créneau, et ses colonnes ne portaient
 * que du texte (« Mardi 8 juillet », « 10h00 »). Impossible d'en tirer une
 * entrée d'agenda, qui demande une vraie date.
 *
 * On ajoute donc la date réelle, la durée et un interrupteur, sans toucher aux
 * libellés : l'espace candidat les affiche déjà, et les créneaux existants
 * doivent continuer de fonctionner.
 */
function ensure_slots_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    db()->exec(
        'CREATE TABLE IF NOT EXISTS cd_agenda_slots (
           id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
           day_label  VARCHAR(40) NOT NULL,
           time_label VARCHAR(12) NOT NULL,
           day_order  TINYINT UNSIGNED NOT NULL DEFAULT 0,
           is_booked  TINYINT(1) NOT NULL DEFAULT 0
         ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
    );
    foreach ([
        'starts_at'    => 'ADD COLUMN starts_at DATETIME NULL',
        'duration_min' => 'ADD COLUMN duration_min SMALLINT UNSIGNED NOT NULL DEFAULT 45',
        'location'     => "ADD COLUMN location VARCHAR(190) NOT NULL DEFAULT ''",
        'active'       => 'ADD COLUMN active TINYINT(1) NOT NULL DEFAULT 1',
        'booked_by'    => "ADD COLUMN booked_by VARCHAR(190) NOT NULL DEFAULT ''",
    ] as $col => $ddl) {
        try {
            $has = db()->query("SHOW COLUMNS FROM cd_agenda_slots LIKE " . db()->quote($col))->fetch();
            if (!$has) db()->exec("ALTER TABLE cd_agenda_slots $ddl");
        } catch (Throwable $e) { /* colonne déjà là : sans gravité */ }
    }
}

/** Jours et mois en toutes lettres — les libellés vus par le candidat. */
function slot_labels(string $startsAt): array
{
    $ts = strtotime($startsAt);
    if ($ts === false) return ['', ''];
    $jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
    $mois  = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
    $jour  = ucfirst($jours[(int) date('w', $ts)]) . ' ' . (int) date('j', $ts) . ' ' . $mois[(int) date('n', $ts)];
    return [mb_substr($jour, 0, 40), date('H\hi', $ts)];
}

/** Un créneau, tel que le lisent le CRM et l'espace candidat. */
function slot_row(array $r): array
{
    $starts = (string) ($r['starts_at'] ?? '');
    return [
        'id' => (int) $r['id'],
        'startsAt' => $starts,
        'dayLabel' => (string) $r['day_label'],
        'timeLabel' => (string) $r['time_label'],
        'durationMin' => (int) ($r['duration_min'] ?? 45),
        'location' => (string) ($r['location'] ?? ''),
        'booked' => (int) $r['is_booked'] === 1,
        'bookedBy' => (string) ($r['booked_by'] ?? ''),
        'active' => (int) ($r['active'] ?? 1) === 1,
    ];
}

function ensure_reminders_schema(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        db()->exec('CREATE TABLE IF NOT EXISTS crm_reminders (
            id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            candidate  VARCHAR(190) NOT NULL,
            due_at     DATETIME NOT NULL,
            reason     VARCHAR(160) NOT NULL DEFAULT \'\',
            priority   VARCHAR(1)   NOT NULL DEFAULT \'\',
            status     VARCHAR(12)  NOT NULL DEFAULT \'ouvert\',
            created_by VARCHAR(160) NOT NULL DEFAULT \'\',
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            done_at    DATETIME NULL,
            done_by    VARCHAR(160) NOT NULL DEFAULT \'\',
            INDEX idx_reminders_open (status, due_at),
            INDEX idx_reminders_cand (candidate)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    } catch (Throwable $e) { /* déjà créée / droits : sans gravité */ }
    // Localisation du candidat, figée sur le rappel : la ligne d'agenda dit
    // « qui » ET « où », sans relire la fiche.
    try {
        $has = db()->query("SHOW COLUMNS FROM crm_reminders LIKE 'zone'")->fetch();
        if (!$has) db()->exec("ALTER TABLE crm_reminders ADD COLUMN zone VARCHAR(160) NOT NULL DEFAULT ''");
    } catch (Throwable $e) { /* colonne déjà là / droits : sans gravité */ }
    // Réparation unique des doublons hérités : avant la règle « un seul rappel
    // ouvert par candidat », chaque prochain contact convenu s'ajoutait aux
    // précédents. On ne garde que la DERNIÈRE décision prise (id le plus
    // grand) et l'on referme les autres. Marquée par un réglage : elle ne
    // repasse pas à chaque requête.
    try {
        if (setting('reminders_dedup_v1') !== '1') {
            db()->exec("UPDATE crm_reminders r
                          JOIN (SELECT candidate, MAX(id) AS keep_id
                                  FROM crm_reminders WHERE status = 'ouvert'
                                 GROUP BY candidate HAVING COUNT(*) > 1) k
                            ON k.candidate = r.candidate
                           SET r.status = 'remplace', r.done_at = NOW()
                         WHERE r.status = 'ouvert' AND r.id <> k.keep_id");
            setting_put('reminders_dedup_v1', '1');
        }
    } catch (Throwable $e) { /* droits insuffisants : la règle s'appliquera aux nouveaux */ }
}

/** Localisation souhaitée d'un candidat (vide si inconnue). */
function candidate_zone(string $name): string
{
    try {
        $st = db()->prepare('SELECT zone FROM crm_candidates WHERE name = ? LIMIT 1');
        $st->execute([$name]);
        return (string) ($st->fetchColumn() ?: '');
    } catch (Throwable $e) { return ''; }
}

/** Crée le rappel de premier contact d'un candidat fraîchement encodé. */
/**
 * Un candidat n'a qu'UNE prochaine étape. Referme donc les autres rappels
 * ouverts du candidat dès qu'un nouveau est posé.
 *
 * Sans cette règle, chaque « prochain contact » convenu au téléphone
 * s'ajoutait aux précédents : deux rappels ouverts, et c'est le plus ANCIEN
 * (échéance la plus proche) qui gagnait partout — bandeau de la fiche, file du
 * jour, agenda. On lisait « nous devons la recontacter le 12 » alors que la
 * décision réelle, prise après, était « elle nous rappelle le 25 ».
 *
 * Statut « remplace » et non « fait » : le rappel n'a pas été traité, il a été
 * remplacé par une décision plus récente. Le journal garde les deux.
 */
function reminders_supersede(string $candidate, int $keepId): void
{
    if ($candidate === '') return;
    try {
        db()->prepare("UPDATE crm_reminders SET status = 'remplace', done_at = NOW()
                        WHERE candidate = ? AND status = 'ouvert' AND id <> ?")
            ->execute([$candidate, $keepId]);
    } catch (Throwable $e) { /* table absente : rien à remplacer */ }
}

function reminder_create(string $candidate, string $priority, string $reason): ?int
{
    ensure_reminders_schema();
    $due = priority_due_at($priority);
    if ($due === null) return null;                            // priorité non renseignée : pas de rappel
    try {
        $u = crm_current_user();
        db()->prepare('INSERT INTO crm_reminders (candidate, due_at, reason, priority, zone, created_by) VALUES (?,?,?,?,?,?)')
            ->execute([$candidate, $due->format('Y-m-d H:i:s'), $reason, $priority, candidate_zone($candidate), mb_substr((string) ($u['name'] ?? ''), 0, 160)]);
        $id = (int) db()->lastInsertId();
        reminders_supersede($candidate, $id);
        return $id;
    } catch (Throwable $e) { return null; }
}

/** Rappels ouverts, les plus en retard d'abord, puis par priorité A→D. */
function reminders_open(): array
{
    ensure_reminders_schema();
    try {
        // Un parcours arrêté ne produit plus de travail : ses rappels sortent de
        // la file, même si la ligne est restée « ouverte » en base.
        $rows = db()->query("SELECT r.* FROM crm_reminders r
              LEFT JOIN crm_candidates c ON c.name = r.candidate
             WHERE r.status = 'ouvert' AND COALESCE(c.closed, 0) = 0
             ORDER BY r.due_at ASC, r.priority ASC, r.id ASC")->fetchAll();
    } catch (Throwable $e) { return []; }
    // L'e-mail de la priorité a-t-il déjà été envoyé à ce candidat ? L'étiquette
    // « Priorité X » posée à l'envoi fait foi — c'est ce qui évite de reproposer
    // une brochure déjà reçue après le contact téléphonique.
    $sent = [];
    try {
        foreach (db()->query("SELECT prospect, tags FROM crm_messages WHERE status = 'envoye' AND tags LIKE '%Priorité %'")->fetchAll() as $m) {
            if (preg_match('/Priorité ([ABCD])/u', (string) $m['tags'], $mm)) $sent[(string) $m['prospect'] . '|' . $mm[1]] = true;
        }
    } catch (Throwable $e) { /* journal indisponible : on proposera l'e-mail */ }
    $tiers = [];
    foreach (priority_tiers() as $t) $tiers[$t['code']] = $t;

    return array_map(static function (array $r) use ($sent, $tiers): array {
        $code = (string) $r['priority'];
        $hasMail = isset($tiers[$code]) && trim((string) $tiers[$code]['mailSubject']) !== '';
        return [
            'id' => (int) $r['id'], 'candidate' => (string) $r['candidate'], 'dueAt' => (string) $r['due_at'],
            'reason' => (string) $r['reason'], 'priority' => $code,
            'zone' => (string) ($r['zone'] ?? ''),
            'createdBy' => (string) $r['created_by'], 'createdAt' => (string) $r['created_at'],
            // Vrai = un e-mail de priorité est prévu et n'est pas encore parti.
            'mailPending' => $hasMail && empty($sent[(string) $r['candidate'] . '|' . $code]),
        ];
    }, $rows);
}

/** Vrai si la colonne de rattachement campagne (module marketing) est en place. */
function crm_has_marketing_cols(): bool
{
    ensure_crm_marketing_schema();
    try {
        return (bool) db()->query("SHOW COLUMNS FROM crm_candidates LIKE 'campaign_id'")->fetch();
    } catch (Throwable $e) { return false; }
}

/** Normalise une date « YYYY-MM-DD » ; renvoie null si vide / invalide. */
function crm_date_or_null($v): ?string
{
    $s = trim((string) ($v ?? ''));
    if ($s === '') return null;
    // accepte YYYY-MM-DD (input type=date) ; tronque un éventuel horaire.
    if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $s, $mm)) return $mm[1];
    return null;
}

/**
 * Crée un candidat saisi à la main dans le CRM. Écrit directement en base
 * (hors cycle /state) et pose les champs d'audit côté serveur : is_manual=1,
 * created_by = consultant connecté, created_at = maintenant.
 */
function create_manual_candidate($b): array
{
    ensure_crm_marketing_schema();
    if (!is_array($b)) out(['error' => 'bad_body'], 422);
    $first = mb_substr(trim((string) ($b['firstName'] ?? '')), 0, 120);
    $last  = mb_substr(trim((string) ($b['lastName'] ?? '')), 0, 120);
    $name  = trim($first . ' ' . $last);
    if ($name === '') $name = mb_substr(trim((string) ($b['name'] ?? '')), 0, 160);
    if ($name === '') out(['error' => 'name_required'], 422);

    // Campagne : n'accepte qu'un id existant, sinon on détache.
    $campaignId = null;
    if (isset($b['campaignId']) && $b['campaignId'] !== null && $b['campaignId'] !== '') {
        $cid = (int) $b['campaignId'];
        $ok = db()->query('SELECT id FROM crm_campaigns WHERE id = ' . $cid . ' AND archived = 0')->fetchColumn();
        if ($ok) $campaignId = $cid;
    }

    // Profil optionnel dès l'encodage : sexe + tranche d'âge (mêmes valeurs que la fiche).
    $gender = in_array($b['gender'] ?? '', ['homme', 'femme'], true) ? (string) $b['gender'] : '';
    $ageBracket = in_array($b['ageBracket'] ?? '', ['<25', '25-35', '35-45', '45-55', '55+'], true) ? (string) $b['ageBracket'] : '';
    // Priorité A/B/C/D choisie dans le formulaire d'ajout (facultative).
    $priority = in_array($b['priority'] ?? '', ['A', 'B', 'C', 'D'], true) ? (string) $b['priority'] : '';

    $u = crm_current_user();
    // Une fiche créée à la main démarre normalement à l'étape 1 : c'est un
    // contact. Si on la crée d'emblée au-delà de la bascule (reprise d'un
    // dossier déjà avancé), elle naît candidat — sinon le statut mentirait
    // jusqu'au prochain enregistrement.
    ensure_parcours_schema();
    $newStageIdx = max(0, (int) ($b['stageIdx'] ?? 0));
    $bornCandidat = $newStageIdx > crm_bascule_idx();
    $pos = (int) db()->query('SELECT COALESCE(MAX(position),0)+1 FROM crm_candidates')->fetchColumn();
    $st = db()->prepare('INSERT INTO crm_candidates
        (position,name,email,zone,opp_id,stage_idx,waiting,updated_label,closed,closure_note,closure_reason,closed_date,
         first_name,last_name,phone,postal_code,lead_status,source,campaign_id,is_manual,notes_text,created_by,created_at,
         gender,age_bracket,priority,person_status,converted_at,converted_by,lang,localite)
        VALUES (?,?,?,?,?,?,0,?,0,\'\',NULL,\'\',?,?,?,?,?,?,?,1,?,?,?,?,?,?,?,?,?,?,?)');
    $createdAt = crm_datetime_or_now($b['createdAt'] ?? null);
    $zoneSaisie = mb_substr(trim((string) ($b['zone'] ?? '')), 0, 160);
    $st->execute([
        $pos, $name,
        isset($b['email']) && trim((string) $b['email']) !== '' ? mb_substr(trim((string) $b['email']), 0, 190) : null,
        $zoneSaisie,
        // Rattachement dès la création : sans lui, chaque nouvelle fiche
        // repartirait sans emplacement et il faudrait relancer la reprise.
        // Le formulaire choisit dans la liste des emplacements, donc le
        // libellé correspond ; en cas de doute on laisse NULL plutôt que
        // de deviner.
        isset($b['oppId']) && $b['oppId'] !== null && $b['oppId'] !== ''
            ? (int) $b['oppId'] : opp_id_for_zone($zoneSaisie),
        $newStageIdx,
        "à l'instant",
        $first, $last,
        mb_substr(trim((string) ($b['phone'] ?? '')), 0, 60),
        mb_substr(trim((string) ($b['postalCode'] ?? '')), 0, 12),
        mb_substr(trim((string) ($b['leadStatus'] ?? '')), 0, 60),
        mb_substr(trim((string) ($b['source'] ?? '')), 0, 120),
        $campaignId,
        isset($b['notes']) && trim((string) $b['notes']) !== '' ? (string) $b['notes'] : null,
        mb_substr((string) ($u['name'] ?? ''), 0, 160),
        $createdAt,
        $gender, $ageBracket, $priority,
        $bornCandidat ? 'candidat' : 'contact',
        $bornCandidat ? $createdAt : null,
        $bornCandidat ? mb_substr((string) ($u['name'] ?? ''), 0, 160) : '',
        tr_lang($b['lang'] ?? 'fr'),
        mb_substr(trim((string) ($b['localite'] ?? '')), 0, 80),
    ]);
    $id = (int) db()->lastInsertId();
    $r = db()->query('SELECT * FROM crm_candidates WHERE id = ' . $id)->fetch();
    // Écriture directe dans une table /state : les autres onglets doivent le
    // savoir (409 + rechargement) plutôt que d'écraser la fiche au prochain
    // enregistrement complet. Le créateur, lui, reçoit la nouvelle révision
    // dans la réponse pour continuer sans conflit.
    crm_bump_state_rev();
    // Suivi : le classement crée le rappel interne de premier contact, daté
    // selon le délai de la priorité (48 h · 5 j ouvrés · 15 j · 90 j).
    $reminderId = $priority !== '' ? reminder_create((string) $r['name'], $priority, 'Premier contact') : null;
    if ($reminderId !== null) reminders_gcal_sync();
    audit_log('candidate_created', 'candidate', (string) $r['name'], ['manual' => true, 'zone' => (string) $r['zone'], 'campaignId' => $r['campaign_id'] !== null ? (int) $r['campaign_id'] : null, 'priority' => $priority]);
    return ['ok' => true, 'rev' => (int) (setting('state_rev') ?? 0), 'reminderId' => $reminderId, 'candidate' => [
        'name' => $r['name'], 'zone' => $r['zone'], 'stageIdx' => (int) $r['stage_idx'],
        'oppId' => isset($r['opp_id']) && $r['opp_id'] !== null ? (int) $r['opp_id'] : null,
        'lang' => tr_lang($r['lang'] ?? 'fr'),
        'email' => $r['email'] ?? '', 'waiting' => false, 'updated' => $r['updated_label'],
        'docState' => (object) [], 'notes' => [],
        'closed' => false, 'closureNote' => '', 'closureReason' => '', 'closedDate' => '',
        'firstName' => (string) $r['first_name'], 'lastName' => (string) $r['last_name'],
        'phone' => (string) $r['phone'], 'postalCode' => (string) ($r['postal_code'] ?? ''), 'localite' => (string) ($r['localite'] ?? ''), 'leadStatus' => (string) $r['lead_status'],
        'source' => (string) $r['source'],
        'campaignId' => $r['campaign_id'] !== null ? (int) $r['campaign_id'] : null,
        'manual' => true, 'notesText' => (string) ($r['notes_text'] ?? ''),
        'createdBy' => (string) $r['created_by'], 'createdAt' => (string) $r['created_at'],
        'gender' => (string) ($r['gender'] ?? ''), 'ageBracket' => (string) ($r['age_bracket'] ?? ''),
        'priority' => (string) ($r['priority'] ?? ''),
        'personStatus' => ((string) ($r['person_status'] ?? 'contact')) === 'candidat' ? 'candidat' : 'contact',
        'convertedAt' => (string) ($r['converted_at'] ?? ''),
        'convertedBy' => (string) ($r['converted_by'] ?? ''),
        'portal' => null,
    ]];
}

/** Normalise un datetime « YYYY-MM-DD HH:MM:SS » ; défaut = maintenant. */
function crm_datetime_or_now($v): string
{
    $s = trim((string) ($v ?? ''));
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return $s . ' 00:00:00';
    if (preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?$/', $s)) return str_replace('T', ' ', $s);
    return date('Y-m-d H:i:s');
}

/** Comme crm_datetime_or_now, mais renvoie NULL si vide / invalide (pas « maintenant »). */
function crm_datetime_or_null($v): ?string
{
    $s = trim((string) ($v ?? ''));
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) return $s . ' 00:00:00';
    if (preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?$/', $s)) return str_replace('T', ' ', $s);
    return null;
}

/** Ligne de campagne normalisée pour le front. */
/** Liste des emplacements d'une campagne (table de liaison). */
function campaign_emplacement_ids(int $campaignId): array
{
    try {
        $st = db()->prepare('SELECT emplacement_id FROM crm_campaign_emplacements WHERE campaign_id = ? ORDER BY emplacement_id');
        $st->execute([$campaignId]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $e) { return []; }
}

/**
 * E-mail de l'étape 1 « Dossier reçu », réécrit par Pierre Boseret (oct.
 * 2026) : remerciements, six questions auxquelles le candidat répond PAR
 * RETOUR D'E-MAIL avant le premier appel, lien vers la page franchise.
 * C'est aussi l'accusé automatique de la page franchise et des leads Meta
 * (`first_stage_email`, API franchise) : un seul texte pour les deux.
 *
 * Trois versions, une seule source : le français va dans l'étape ; le
 * néerlandais fourni par le client est enregistré comme traduction RELUE
 * (`manuel`) ; l'anglais comme traduction automatique (`ia`, à relire dans
 * Étapes du parcours → « 🌐 Traductions ») — il existe ainsi même sans clé IA.
 * Mêmes variables et même lien dans les trois (`tr_invariants`).
 */
const ETAPE1_2026_10_FR = "Bonjour {prenom},\n\n"
    . "Nous vous remercions pour l’intérêt que vous portez à notre concept de boulangerie « L’Atelier by… ». Nous sommes ravis d’apprendre que vous envisagez d’ouvrir votre propre boulangerie avec notre concept.\n\n"
    . "Comme nous envisageons de partager votre projet, et avant de vous contacter, nous vous demandons de répondre aux questions suivantes qui nous permettront de cerner vos ambitions :\n"
    . "1. Quel âge avez-vous ?\n"
    . "2. Quelle est votre situation professionnelle actuelle ?\n"
    . "3. Êtes-vous ou avez-vous été indépendant ?\n"
    . "4. Envisagez-vous d’exploiter votre business en famille ?\n"
    . "5. Avez-vous une expérience managériale ?\n"
    . "6. Quels sont les fonds propres dont vous disposez pour investir dans votre business ?\n\n"
    . "Lors de notre entretien, nous aurons l’occasion de parler de toutes les étapes et de préparer la suite de votre projet.\n\n"
    . "Dès votre retour de mail, nous vous rappelons.\n"
    . "Nous serons ravis de vous rencontrer par la suite.\n\n"
    . "{{acces}}"
    . "👉 Découvrir notre concept : https://franchise.atelierby.be/\n\n"
    . "Bien cordialement\n\n"
    . "Pierre Boseret\n"
    . "Chercheur de Franchisés talentueux pour L’Atelier by…";

const ETAPE1_2026_10_NL = "Hallo {prenom},\n\n"
    . "Hartelijk dank voor uw interesse in ons bakkerijconcept „L’Atelier by…“. We zijn blij te horen dat u overweegt om met ons concept uw eigen bakkerij te openen.\n\n"
    . "Aangezien wij overwegen om uw project te ondersteunen, en voordat wij contact met u opnemen, vragen wij u de volgende vragen te beantwoorden, zodat wij een beeld kunnen krijgen van uw ambities:\n"
    . "1. Hoe oud bent u?\n"
    . "2. Wat is uw huidige beroepssituatie?\n"
    . "3. Bent u zelfstandig ondernemer of bent u dat ooit geweest?\n"
    . "4. Bent u van plan om uw bedrijf samen met uw partner te runnen?\n"
    . "5. Heeft u leidinggevende ervaring?\n"
    . "6. Over hoeveel eigen vermogen beschikt u om in uw bedrijf te investeren?\n\n"
    . "Tijdens ons gesprek zullen we de gelegenheid hebben om alle stappen te bespreken en de verdere uitwerking van uw project voor te bereiden.\n\n"
    . "Zodra we uw e-mail hebben ontvangen, bellen we u terug.\n"
    . "We kijken ernaar uit om u daarna te ontmoeten.\n\n"
    . "{{acces}}"
    . "👉 Ontdek ons concept: https://franchise.atelierby.be/\n\n"
    . "Met vriendelijke groeten\n\n"
    . "Pierre Boseret\n"
    . "Op zoek naar getalenteerde franchisenemers voor L’Atelier by…";

const ETAPE1_2026_10_EN = "Hello {prenom},\n\n"
    . "Thank you for your interest in our bakery concept “L’Atelier by…”. We are delighted to hear that you are considering opening your own bakery with our concept.\n\n"
    . "As we are considering supporting your project, and before contacting you, we kindly ask you to answer the following questions, which will help us understand your ambitions:\n"
    . "1. How old are you?\n"
    . "2. What is your current professional situation?\n"
    . "3. Are you, or have you ever been, self-employed?\n"
    . "4. Do you plan to run your business as a family?\n"
    . "5. Do you have management experience?\n"
    . "6. How much equity do you have available to invest in your business?\n\n"
    . "During our meeting, we will have the opportunity to discuss all the steps and prepare the next stages of your project.\n\n"
    . "As soon as we receive your reply by e-mail, we will call you back.\n"
    . "We look forward to meeting you afterwards.\n\n"
    . "{{acces}}"
    . "👉 Discover our concept: https://franchise.atelierby.be/\n\n"
    . "Kind regards\n\n"
    . "Pierre Boseret\n"
    . "Seeking talented franchisees for L’Atelier by…";

/**
 * Reprise UNIQUE (drapeau `etape1_accuse_2026_10`) : pose le texte ci-dessus
 * dans l'étape 1 et ses traductions. L'objet de l'étape n'est pas touché (le
 * client n'en a pas donné). L'ancien corps est gardé en sauvegarde
 * (`etape1_corps_avant_2026_10`) ; s'il donnait l'accès à l'espace candidat
 * ({acces_portail} — le mot de passe d'un compte tout juste ouvert ne voyage
 * QUE dans cet e-mail), le bloc est gardé, juste avant le lien. Avance
 * `state_rev` : un onglet ouvert recharge au lieu de réécrire l'ancien texte
 * (write_state réécrit les étapes d'un bloc). On ne repasse jamais derrière
 * une correction faite ensuite par le client.
 */
function crm_etape1_accuse_2026_10(): void
{
    try {
        if (setting('etape1_accuse_2026_10') === '1') return;
        $r = db()->query('SELECT id, email_body FROM crm_stages ORDER BY position LIMIT 1')->fetch();
        if (!$r) return;                                   // pas encore d'étapes : on repassera
        $avant = (string) ($r['email_body'] ?? '');
        $acces = strpos($avant, '{acces_portail}') !== false ? "{acces_portail}\n\n" : '';
        $fr = str_replace('{{acces}}', $acces, ETAPE1_2026_10_FR);
        if (trim($avant) !== $fr) {
            if (setting('etape1_corps_avant_2026_10') === null) setting_put('etape1_corps_avant_2026_10', $avant);
            db()->prepare('UPDATE crm_stages SET email_body = ? WHERE id = ?')->execute([$fr, (int) $r['id']]);
            crm_bump_state_rev();
        }
        $pdo = db();
        tr_store($pdo, $fr, 'nl', str_replace('{{acces}}', $acces, ETAPE1_2026_10_NL), 'manuel', 'Pierre Boseret (texte fourni)');
        if (!tr_lookup($pdo, $fr, 'en')) tr_store($pdo, $fr, 'en', str_replace('{{acces}}', $acces, ETAPE1_2026_10_EN), 'ia');
        setting_put('etape1_accuse_2026_10', '1');
        audit_log('stage1_email_2026_10', 'settings', 'Dossier reçu', ['acces_portail' => $acces !== '']);
    } catch (Throwable $e) { error_log('etape1_accuse_2026_10: ' . $e->getMessage()); }
}

/**
 * Objet de l'e-mail « Dossier reçu », choisi par le client (oct. 2026) : il
 * suit le texte de Pierre Boseret (intérêt pour le concept) au lieu de
 * « Bonne réception de votre candidature ». Reprise UNIQUE (drapeau
 * `etape1_objet_2026_10`), ancien objet gardé (`etape1_objet_avant_2026_10`),
 * NL et EN en traduction automatique (`ia`, à relire), `state_rev` avancé.
 */
function crm_etape1_objet_2026_10(): void
{
    try {
        if (setting('etape1_objet_2026_10') === '1') return;
        $r = db()->query('SELECT id, email_subject FROM crm_stages ORDER BY position LIMIT 1')->fetch();
        if (!$r) return;
        $fr = 'Votre projet de boulangerie L’Atelier by…';
        $avant = (string) ($r['email_subject'] ?? '');
        if (trim($avant) !== $fr) {
            if (setting('etape1_objet_avant_2026_10') === null) setting_put('etape1_objet_avant_2026_10', $avant);
            db()->prepare('UPDATE crm_stages SET email_subject = ? WHERE id = ?')->execute([$fr, (int) $r['id']]);
            crm_bump_state_rev();
        }
        $pdo = db();
        if (!tr_lookup($pdo, $fr, 'nl')) tr_store($pdo, $fr, 'nl', 'Uw bakkerijproject met L’Atelier by…', 'ia');
        if (!tr_lookup($pdo, $fr, 'en')) tr_store($pdo, $fr, 'en', 'Your bakery project with L’Atelier by…', 'ia');
        setting_put('etape1_objet_2026_10', '1');
        audit_log('stage1_subject_2026_10', 'settings', 'Dossier reçu', null);
    } catch (Throwable $e) { error_log('etape1_objet_2026_10: ' . $e->getMessage()); }
}

/**
 * « Questionnaire candidat à la franchise » (document Word du client, oct.
 * 2026 : « rajouter un formulaire dans le CRM », maquette validée « ok pour
 * tout »). Neuf sections ; prénom, nom et e-mail ne sont pas redemandés (le
 * lien est nominatif), l'âge se calcule depuis la date de naissance, la
 * « Signature » devient une case de certification (la date de remplissage
 * est enregistrée d'office). Obligatoires : fonds propres, échéance, activité
 * principale, « pourquoi franchisé », quand vous contacter, certification.
 * « Quand pouvons-nous vous contacter ? » = calendrier + moments (client :
 * « un date picker et plusieurs options »), qui pose le rappel.
 *
 * Chaque texte : [français, néerlandais, anglais]. NL et EN FOURNIS (crédit
 * Anthropic épuisé), posés en « automatique » à relire dans Paramètres →
 * Formulaires → « 🌐 Traductions » ; jamais par-dessus une traduction déjà là.
 */
/**
 * La question « photo » du questionnaire franchise (client, oct. 2026 :
 * « rajouter dans le formulaire la demande de photo du candidat ; s'il ne la
 * met pas, l'opérateur recruteur doit pouvoir la mettre via la fiche »).
 * Facultative ; à la fin de la section « Informations générales ».
 */
const QUESTION_PHOTO_2026_10 = ['t' => 'photo', 'l' => ['Votre photo (facultatif)', 'Uw foto (facultatief)', 'Your photo (optional)'],
    'h' => ['Une photo récente, de face — prise avec votre téléphone ou choisie dans vos fichiers.',
            'Een recente foto, van voren — genomen met uw telefoon of gekozen uit uw bestanden.',
            'A recent photo, facing the camera — taken with your phone or chosen from your files.']];

const QUESTIONNAIRE_FRANCHISE_2026_10 = [
    'nom' => ['Questionnaire candidat à la franchise', 'Vragenlijst voor kandidaat-franchisenemers', 'Franchise candidate questionnaire'],
    'intro' => [
        "Mieux vous connaître et évaluer votre projet d’entreprise.\nCe questionnaire a pour objectif de mieux comprendre votre parcours, vos motivations, vos objectifs et les moyens dont vous disposez pour envisager une activité de franchisé indépendant. Répondez aussi précisément que possible. Toutes les informations financières et personnelles fournies resteront strictement confidentielles et respectueuses des normes RGPD. Toutefois, elles sont nécessaires à l’évaluation du projet.",
        "Beter kennismaken en uw ondernemingsproject beoordelen.\nMet deze vragenlijst willen we uw loopbaan, uw motivatie, uw doelstellingen en de middelen waarover u beschikt om een activiteit als zelfstandig franchisenemer te overwegen, beter begrijpen. Antwoord zo nauwkeurig mogelijk. Alle financiële en persoonlijke informatie die u verstrekt, blijft strikt vertrouwelijk en wordt behandeld volgens de AVG-normen. Ze is echter noodzakelijk om het project te beoordelen.",
        "Getting to know you better and assessing your business project.\nThis questionnaire aims to better understand your background, your motivations, your objectives and the resources available to you to consider a business as an independent franchisee. Please answer as precisely as possible. All financial and personal information you provide will remain strictly confidential and will be handled in accordance with GDPR standards. It is, however, necessary to assess the project.",
    ],
    // Sous-titre du micro-module de l'étape 1 (espace candidat).
    'module' => ['Mieux vous connaître et évaluer votre projet d’entreprise', 'Beter kennismaken en uw ondernemingsproject beoordelen', 'Getting to know you better and assessing your business project'],
    'champs' => [
        ['t' => 'section', 'l' => ['Informations générales', 'Algemene informatie', 'General information'],
         'h' => ['Prénom, nom et e-mail : repris de votre dossier — pas besoin de les ressaisir. Votre âge est calculé à partir de votre date de naissance.',
                 'Voornaam, naam en e-mailadres: overgenomen uit uw dossier — u hoeft ze niet opnieuw in te vullen. Uw leeftijd wordt berekend op basis van uw geboortedatum.',
                 'First name, last name and e-mail: taken from your file — no need to enter them again. Your age is calculated from your date of birth.']],
        ['t' => 'date', 'l' => ['Date de naissance', 'Geboortedatum', 'Date of birth']],
        ['t' => 'text', 'l' => ['Lieu de naissance', 'Geboorteplaats', 'Place of birth']],
        ['t' => 'text', 'l' => ['Nationalité', 'Nationaliteit', 'Nationality']],
        ['t' => 'text', 'l' => ['Adresse', 'Adres', 'Address']],
        ['t' => 'text', 'l' => ['Code postal et ville', 'Postcode en gemeente', 'Postcode and town']],
        ['t' => 'text', 'l' => ['Téléphone', 'Telefoon', 'Telephone']],
        ['t' => 'choice', 'l' => ['Situation familiale (facultatif)', 'Gezinssituatie (facultatief)', 'Family situation (optional)'],
         'o' => [['Célibataire', 'Alleenstaand', 'Single'], ['Marié(e)', 'Gehuwd', 'Married'], ['Cohabitant(e)', 'Samenwonend', 'Cohabiting'],
                 ['Autre', 'Andere', 'Other'], ['Je préfère ne pas répondre', 'Ik antwoord liever niet', 'I prefer not to say']]],
        ['t' => 'textarea', 'l' => ['Avez-vous des personnes à charge dont il faudrait tenir compte dans l’organisation du projet ?',
                                    'Heeft u personen ten laste met wie rekening moet worden gehouden bij de organisatie van het project?',
                                    'Do you have dependants who should be taken into account when organising the project?']],
        ['t' => 'text', 'l' => ['Si vous souhaitez les mentionner, indiquez le nombre d’enfants et leur âge (facultatif).',
                                'Als u dat wenst, vermeld dan het aantal kinderen en hun leeftijd (facultatief).',
                                'If you wish to mention them, state the number of children and their ages (optional).']],
        QUESTION_PHOTO_2026_10,

        ['t' => 'section', 'l' => ['Situation professionnelle et parcours', 'Beroepssituatie en loopbaan', 'Professional situation and background']],
        ['t' => 'text', 'l' => ['Quelle est votre activité professionnelle actuelle ?', 'Wat is uw huidige beroepsactiviteit?', 'What is your current professional activity?']],
        ['t' => 'experience', 'l' => ['Décrivez vos expériences professionnelles précédentes (fonction, entreprise/secteur, période) et vos principales responsabilités.',
                                      'Beschrijf uw eerdere werkervaringen (functie, bedrijf/sector, periode) en uw belangrijkste verantwoordelijkheden.',
                                      'Describe your previous work experience (position, company/sector, period) and your main responsibilities.']],
        ['t' => 'textarea', 'l' => ['Avez-vous déjà exercé une fonction de gestion, de direction ou d’encadrement d’équipe ? Si oui, précisez.',
                                    'Heeft u al een beheers-, directie- of leidinggevende functie uitgeoefend? Zo ja, licht toe.',
                                    'Have you ever held a management, executive or team leadership position? If so, please specify.']],
        ['t' => 'textarea', 'l' => ['Avez-vous une expérience dans la vente, le commerce, la relation client ou le développement commercial ?',
                                    'Heeft u ervaring in verkoop, handel, klantenrelaties of commerciële ontwikkeling?',
                                    'Do you have experience in sales, retail, customer relations or business development?']],
        ['t' => 'textarea', 'l' => ['Avez-vous déjà été indépendant, entrepreneur ou franchisé ? Décrivez cette expérience, le cas échéant.',
                                    'Bent u al zelfstandige, ondernemer of franchisenemer geweest? Beschrijf die ervaring, indien van toepassing.',
                                    'Have you ever been self-employed, an entrepreneur or a franchisee? If so, describe this experience.']],

        ['t' => 'section', 'l' => ['Formation et compétences', 'Opleiding en vaardigheden', 'Education and skills']],
        ['t' => 'choice', 'l' => ['Niveau d’études', 'Opleidingsniveau', 'Level of education'],
         'o' => [['Secondaire', 'Secundair', 'Secondary'], ['Supérieur non universitaire', 'Hoger niet-universitair', 'Higher education (non-university)'],
                 ['Universitaire', 'Universitair', 'University'], ['Autre', 'Andere', 'Other']]],
        ['t' => 'textarea', 'l' => ['Diplômes obtenus et domaines d’études', 'Behaalde diploma’s en studierichtingen', 'Qualifications obtained and fields of study']],
        ['t' => 'textarea', 'l' => ['Formations complémentaires, certifications ou compétences spécifiques', 'Aanvullende opleidingen, certificaten of specifieke vaardigheden', 'Additional training, certifications or specific skills']],
        ['t' => 'textarea', 'l' => ['Quelles sont, selon vous, vos trois principales forces professionnelles ?', 'Wat zijn volgens u uw drie belangrijkste professionele sterktes?', 'What do you consider to be your three main professional strengths?']],
        ['t' => 'textarea', 'l' => ['Quelles compétences souhaiteriez-vous encore développer avant de lancer votre activité ?', 'Welke vaardigheden wilt u nog ontwikkelen voordat u uw activiteit opstart?', 'Which skills would you still like to develop before launching your business?']],

        ['t' => 'section', 'l' => ['Projet et moyens financiers', 'Project en financiële middelen', 'Project and financial resources']],
        ['t' => 'choice', 'r' => true, 'l' => ['Quels fonds propres pourriez-vous consacrer au projet ?', 'Hoeveel eigen middelen zou u in het project kunnen investeren?', 'How much of your own capital could you put into the project?'],
         'h' => ['À préciser selon le budget d’investissement, sans communiquer de détails non nécessaires.', 'Te bepalen volgens het investeringsbudget, zonder onnodige details mee te delen.', 'To be specified according to the investment budget, without sharing unnecessary details.'],
         'o' => [['0 à 10 000 €', '0 tot 10.000 €', '€0 to €10,000'], ['10 000 à 40 000 €', '10.000 tot 40.000 €', '€10,000 to €40,000'], ['40 000 à 70 000 €', '40.000 tot 70.000 €', '€40,000 to €70,000'],
                 ['Plus de 70 000 €', 'Meer dan 70.000 €', 'More than €70,000'], ['À déterminer', 'Nog te bepalen', 'To be determined']]],
        ['t' => 'choice', 'l' => ['Êtes-vous propriétaire de votre logement ?', 'Bent u eigenaar van uw woning?', 'Do you own your home?'],
         'o' => [['Oui', 'Ja', 'Yes'], ['Non', 'Nee', 'No'], ['Je préfère ne pas répondre', 'Ik antwoord liever niet', 'I prefer not to say']]],
        ['t' => 'choice', 'l' => ['Avez-vous déjà établi un budget prévisionnel pour votre projet ?', 'Heeft u al een begroting voor uw project opgesteld?', 'Have you already drawn up a projected budget for your project?'],
         'o' => [['Oui', 'Ja', 'Yes'], ['Non', 'Nee', 'No'], ['En cours', 'Ermee bezig', 'In progress']]],
        ['t' => 'textarea', 'l' => ['Envisagez-vous un financement complémentaire (prêt bancaire, associé, autre) ?', 'Overweegt u bijkomende financiering (banklening, vennoot, andere)?', 'Are you considering additional financing (bank loan, partner, other)?']],
        ['t' => 'text', 'l' => ['Quel montant d’investissement global avez-vous en tête, si vous le connaissez ?', 'Welk totaal investeringsbedrag heeft u in gedachten, als u het al kent?', 'What overall investment amount do you have in mind, if you know it?']],

        ['t' => 'section', 'l' => ['Motivations et connaissance de la franchise', 'Motivatie en kennis van franchising', 'Motivation and knowledge of franchising']],
        ['t' => 'textarea', 'r' => true, 'l' => ['Pourquoi souhaitez-vous devenir franchisé indépendant ?', 'Waarom wilt u zelfstandig franchisenemer worden?', 'Why do you want to become an independent franchisee?']],
        ['t' => 'textarea', 'l' => ['Pourquoi ce secteur d’activité vous intéresse-t-il ?', 'Waarom spreekt deze sector u aan?', 'Why does this business sector interest you?']],
        ['t' => 'textarea', 'l' => ['Qu’attendez-vous du franchiseur (formation, accompagnement, outils, notoriété, soutien commercial, etc.) ?',
                                    'Wat verwacht u van de franchisegever (opleiding, begeleiding, tools, bekendheid, commerciële ondersteuning, enz.)?',
                                    'What do you expect from the franchisor (training, support, tools, brand awareness, sales support, etc.)?']],
        ['t' => 'textarea', 'l' => ['Quelles sont, selon vous, les principales responsabilités d’un franchisé ?', 'Wat zijn volgens u de belangrijkste verantwoordelijkheden van een franchisenemer?', 'In your view, what are the main responsibilities of a franchisee?']],
        ['t' => 'textarea', 'l' => ['Qu’est-ce qui vous attire dans le fait d’entreprendre tout en rejoignant un réseau ?', 'Wat spreekt u aan in ondernemen binnen een netwerk?', 'What attracts you to running your own business while joining a network?']],
        ['t' => 'textarea', 'l' => ['Avez-vous identifié des contraintes ou des risques liés à ce projet ? Lesquels ?', 'Heeft u beperkingen of risico’s rond dit project vastgesteld? Welke?', 'Have you identified any constraints or risks related to this project? Which ones?']],

        ['t' => 'section', 'l' => ['Disponibilité et organisation', 'Beschikbaarheid en organisatie', 'Availability and organisation']],
        ['t' => 'choice', 'r' => true, 'l' => ['À quelle échéance souhaiteriez-vous démarrer votre activité ?', 'Wanneer zou u uw activiteit willen opstarten?', 'When would you like to start your business?'],
         'o' => [['Dès que possible', 'Zo snel mogelijk', 'As soon as possible'], ['Dans les 3 à 6 mois', 'Binnen 3 tot 6 maanden', 'Within 3 to 6 months'],
                 ['Dans 6 à 12 mois', 'Binnen 6 tot 12 maanden', 'Within 6 to 12 months'], ['Plus tard', 'Later', 'Later']]],
        ['t' => 'choice', 'r' => true, 'l' => ['Le projet serait-il votre activité principale ?', 'Zou het project uw hoofdactiviteit zijn?', 'Would the project be your main activity?'],
         'o' => [['Oui', 'Ja', 'Yes'], ['Non', 'Nee', 'No'], ['À déterminer', 'Nog te bepalen', 'To be determined']]],
        ['t' => 'textarea', 'l' => ['Combien de temps pourriez-vous consacrer au lancement puis à la gestion quotidienne de l’activité ?',
                                    'Hoeveel tijd zou u kunnen besteden aan de opstart en daarna aan het dagelijkse beheer van de activiteit?',
                                    'How much time could you devote to the launch and then to the day-to-day running of the business?']],
        ['t' => 'textarea', 'l' => ['Quelles contraintes personnelles ou professionnelles pourraient influencer votre disponibilité ? (facultatif)',
                                    'Welke persoonlijke of professionele beperkingen kunnen uw beschikbaarheid beïnvloeden? (facultatief)',
                                    'What personal or professional constraints could affect your availability? (optional)']],
        ['t' => 'choice', 'l' => ['Êtes-vous prêt(e) à suivre une formation initiale et à respecter les procédures du réseau ?',
                                  'Bent u bereid een initiële opleiding te volgen en de procedures van het netwerk na te leven?',
                                  'Are you prepared to follow initial training and to comply with the network’s procedures?'],
         'o' => [['Oui', 'Ja', 'Yes'], ['Non', 'Nee', 'No'], ['J’aimerais en discuter', 'Ik bespreek dit graag', 'I would like to discuss it']]],

        ['t' => 'section', 'l' => ['Intérêts personnels et ambitions', 'Persoonlijke interesses en ambities', 'Personal interests and ambitions']],
        ['t' => 'textarea', 'l' => ['Quels sont vos hobbies, centres d’intérêt ou activités en dehors du travail ?', 'Wat zijn uw hobby’s, interesses of activiteiten buiten het werk?', 'What are your hobbies, interests or activities outside work?']],
        ['t' => 'textarea', 'l' => ['Quelles sont vos ambitions professionnelles à 3 à 5 ans ?', 'Wat zijn uw professionele ambities voor de komende 3 tot 5 jaar?', 'What are your professional ambitions over the next 3 to 5 years?']],
        ['t' => 'textarea', 'l' => ['Quelles sont vos ambitions personnelles à 3 à 5 ans ?', 'Wat zijn uw persoonlijke ambities voor de komende 3 tot 5 jaar?', 'What are your personal ambitions over the next 3 to 5 years?']],
        ['t' => 'textarea', 'l' => ['Qu’est-ce qui vous motive au quotidien et vous donne envie de vous lever le matin ?', 'Wat motiveert u dagelijks en zorgt ervoor dat u ’s ochtends graag opstaat?', 'What motivates you every day and makes you want to get up in the morning?']],
        ['t' => 'textarea', 'l' => ['Comment définiriez-vous la réussite de votre projet ?', 'Hoe zou u het succes van uw project omschrijven?', 'How would you define the success of your project?']],

        ['t' => 'section', 'l' => ['Dernières questions', 'Laatste vragen', 'Final questions']],
        ['t' => 'textarea', 'l' => ['Quels sont les principaux points sur lesquels vous souhaiteriez être accompagné(e) ?', 'Op welke punten zou u vooral begeleid willen worden?', 'On which main points would you like to receive support?']],
        ['t' => 'textarea', 'l' => ['Quelles questions souhaitez-vous poser au franchiseur avant de prendre votre décision ?', 'Welke vragen wilt u de franchisegever stellen voordat u uw beslissing neemt?', 'What questions would you like to ask the franchisor before making your decision?']],
        ['t' => 'textarea', 'l' => ['Y a-t-il un élément important de votre parcours ou de votre projet que vous souhaitez ajouter ?', 'Is er nog een belangrijk element uit uw loopbaan of uw project dat u wilt toevoegen?', 'Is there anything important about your background or your project that you would like to add?']],
        ['t' => 'dispo', 'r' => true, 'l' => ['Quand pouvons-nous vous contacter ?', 'Wanneer mogen we u contacteren?', 'When can we contact you?'],
         'h' => ['Choisissez un ou plusieurs jours dans le calendrier, puis les moments où vous êtes joignable.', 'Kies een of meer dagen in de kalender en daarna de momenten waarop u bereikbaar bent.', 'Choose one or more days in the calendar, then the times when you can be reached.'],
         'o' => [['Matin (9 h – 12 h)', 'Ochtend (9 u – 12 u)', 'Morning (9 am – 12 pm)'], ['Midi (12 h – 14 h)', 'Middag (12 u – 14 u)', 'Midday (12 pm – 2 pm)'],
                 ['Après-midi (14 h – 17 h)', 'Namiddag (14 u – 17 u)', 'Afternoon (2 pm – 5 pm)'], ['Soir (17 h – 20 h)', 'Avond (17 u – 20 u)', 'Evening (5 pm – 8 pm)']]],

        ['t' => 'section', 'l' => ['Validation', 'Bevestiging', 'Confirmation']],
        ['t' => 'multi', 'r' => true, 'l' => ['Certification', 'Verklaring', 'Declaration'],
         'h' => ['La date de remplissage est enregistrée automatiquement.', 'De datum van invulling wordt automatisch geregistreerd.', 'The date of completion is recorded automatically.'],
         'o' => [['Je certifie que les informations fournies dans ce questionnaire sont exactes.', 'Ik verklaar dat de informatie in deze vragenlijst juist is.', 'I certify that the information provided in this questionnaire is accurate.']]],
    ],
];

/**
 * Reprise UNIQUE (drapeau `questionnaire_franchise_2026_10`) : crée le
 * questionnaire ci-dessus (jamais en double : un formulaire actif du même nom
 * est repris tel quel), pose ses traductions NL/EN là où il n'y en a pas, et
 * le relie à l'étape 1 « Dossier reçu » À LA PLACE du questionnaire qu'elle
 * portait (« Quand pouvons-nous vous contacter ? » — client : un seul lien, un
 * seul formulaire). L'ancien formulaire n'est ni supprimé ni archivé, ses
 * réponses restent lisibles ; le rattachement d'avant est gardé dans
 * `questionnaire_etape1_avant_2026_10`. Avance `state_rev`.
 */
function crm_questionnaire_franchise_2026_10(): void
{
    try {
        if (setting('questionnaire_franchise_2026_10') === '1') return;
        $pdo = db();
        if ((int) $pdo->query('SELECT COUNT(*) FROM crm_stages')->fetchColumn() === 0) return;   // pas encore d'étapes
        ensure_forms_schema();
        ensure_stage_modules_schema();
        $Q = QUESTIONNAIRE_FRANCHISE_2026_10;
        $nom = $Q['nom'][0];
        $st = $pdo->prepare('SELECT id FROM crm_forms WHERE name = ? AND archived = 0 ORDER BY id LIMIT 1');
        $st->execute([$nom]);
        $id = (int) ($st->fetchColumn() ?: 0);
        if ($id === 0) {
            $pos = (int) $pdo->query('SELECT COALESCE(MAX(position), -1) + 1 FROM crm_forms')->fetchColumn();
            $pdo->prepare('INSERT INTO crm_forms (position, name, intro, created_by) VALUES (?,?,?,?)')
                ->execute([$pos, $nom, mb_substr($Q['intro'][0], 0, 500), 'Reprise (oct. 2026)']);
            $id = (int) $pdo->lastInsertId();
            form_replace_fields($id, array_map(fn ($c) => [
                'label' => $c['l'][0], 'ftype' => $c['t'], 'required' => !empty($c['r']),
                'help' => $c['h'][0] ?? '', 'options' => array_map(fn ($o) => $o[0], $c['o'] ?? []),
            ], $Q['champs']));
        }
        // Traductions fournies, à relire ; une traduction déjà là reste.
        $textes = [$Q['nom'], $Q['intro'], $Q['module']];
        foreach ($Q['champs'] as $c) {
            $textes[] = $c['l'];
            if (isset($c['h'])) $textes[] = $c['h'];
            foreach ($c['o'] ?? [] as $o) $textes[] = $o;
        }
        foreach ($textes as $t) {
            foreach (['nl' => 1, 'en' => 2] as $lang => $k) {
                if (!tr_lookup($pdo, $t[0], $lang)) tr_store($pdo, $t[0], $lang, $t[$k], 'ia', 'traduction fournie (oct. 2026)');
            }
        }
        // Étape 1 : son questionnaire devient celui-ci.
        $mods = $pdo->query("SELECT id, config FROM crm_stage_modules WHERE stage_idx = 0 AND module_key = 'questionnaire' ORDER BY position, id")->fetchAll();
        if ($mods) {
            $cfg = json_decode((string) ($mods[0]['config'] ?? ''), true);
            if (!is_array($cfg)) $cfg = [];
            if ((int) ($cfg['formId'] ?? 0) !== $id) {
                if (setting('questionnaire_etape1_avant_2026_10') === null) {
                    setting_put('questionnaire_etape1_avant_2026_10', json_encode(['moduleId' => (int) $mods[0]['id'], 'formId' => (int) ($cfg['formId'] ?? 0)]));
                }
                $cfg['formId'] = $id;
                $pdo->prepare('UPDATE crm_stage_modules SET config = ?, title = ?, subtitle = ?, enabled = 1 WHERE id = ?')
                    ->execute([json_encode($cfg, JSON_UNESCAPED_UNICODE), $nom, $Q['module'][0], (int) $mods[0]['id']]);
            }
        } else {
            $pdo->prepare('INSERT INTO crm_stage_modules (stage_idx, position, module_key, title, subtitle, config, required, enabled, created_by)
                           VALUES (0, 0, \'questionnaire\', ?, ?, ?, 0, 1, ?)')
                ->execute([$nom, $Q['module'][0], json_encode(['formId' => $id]), 'Reprise (oct. 2026)']);
        }
        crm_bump_state_rev();
        setting_put('questionnaire_franchise_2026_10', '1');
        audit_log('questionnaire_franchise_2026_10', 'form', $nom, ['formId' => $id]);
    } catch (Throwable $e) { error_log('questionnaire_franchise_2026_10: ' . $e->getMessage()); }
}

/**
 * Reprise UNE fois : la question « Votre photo » rejoint le questionnaire
 * franchise déjà en base, à la fin de sa première section — INSÉRÉE (les
 * autres questions gardent leur identifiant, donc leurs réponses), jamais en
 * double ; libellé et aide en NL/EN fournis (à relire).
 */
function crm_questionnaire_photo_2026_10(): void
{
    try {
        if (setting('questionnaire_photo_2026_10') === '1') return;
        if (setting('questionnaire_franchise_2026_10') !== '1') return;   // le questionnaire n'existe pas encore
        $pdo = db();
        $Q = QUESTIONNAIRE_FRANCHISE_2026_10;
        $P = QUESTION_PHOTO_2026_10;
        $st = $pdo->prepare('SELECT id FROM crm_forms WHERE name = ? AND archived = 0 ORDER BY id LIMIT 1');
        $st->execute([$Q['nom'][0]]);
        $id = (int) ($st->fetchColumn() ?: 0);
        if ($id > 0) {
            $f = $pdo->prepare('SELECT id, position, ftype FROM crm_form_fields WHERE form_id = ? ORDER BY position, id');
            $f->execute([$id]);
            $champs = $f->fetchAll();
            if (!array_filter($champs, fn ($c) => $c['ftype'] === 'photo')) {
                // Avant la DEUXIÈME section (fin de « Informations générales »), sinon à la fin.
                $sections = array_values(array_filter($champs, fn ($c) => $c['ftype'] === 'section'));
                $pos = count($sections) >= 2 ? (int) $sections[1]['position']
                     : ($champs ? (int) end($champs)['position'] + 1 : 0);
                $pdo->beginTransaction();
                $pdo->prepare('UPDATE crm_form_fields SET position = position + 1 WHERE form_id = ? AND position >= ?')->execute([$id, $pos]);
                $pdo->prepare('INSERT INTO crm_form_fields (form_id, position, label, ftype, options, required, help) VALUES (?,?,?,?,NULL,0,?)')
                    ->execute([$id, $pos, $P['l'][0], 'photo', $P['h'][0]]);
                $pdo->commit();
                crm_bump_state_rev();
                audit_log('questionnaire_photo_2026_10', 'form', $Q['nom'][0], ['formId' => $id, 'position' => $pos]);
            }
        }
        foreach ([$P['l'], $P['h']] as $t) {
            foreach (['nl' => 1, 'en' => 2] as $lang => $k) {
                if (!tr_lookup($pdo, $t[0], $lang)) tr_store($pdo, $t[0], $lang, $t[$k], 'ia', 'traduction fournie (oct. 2026)');
            }
        }
        setting_put('questionnaire_photo_2026_10', '1');
    } catch (Throwable $e) {
        try { if (db()->inTransaction()) db()->rollBack(); } catch (Throwable $e2) { /* rien */ }
        error_log('questionnaire_photo_2026_10: ' . $e->getMessage());
    }
}

/**
 * E-mail « Dossier reçu » : texte du client (oct. 2026, « ceci dans le mail
 * lors de la réception de la candidature »), qui remplace les six questions
 * — le questionnaire les pose. Le bouton « 👉 Compléter le formulaire » suit
 * le paragraphe qui l'annonce ({formulaire} = lien nominatif du questionnaire
 * de l'étape 1, dans l'e-mail du CRM comme dans l'accusé automatique de la
 * page franchise). « Bonjour {prenom} » et la signature de Pierre Boseret
 * gardés (validé sur maquette) ; plus de lien « Découvrir notre concept ».
 */
const ETAPE1_FORM_2026_10 = [
    'fr' => "Bonjour {prenom},\n\n"
        . "Nous vous remercions pour l’intérêt que vous portez à notre enseigne de boulangerie L’Atelier by….\n\n"
        . "Nous serions ravis de faire plus ample connaissance avec vous et d’échanger sur la possibilité de construire ensemble un projet entrepreneurial dans lequel vous seriez l’acteur principal, en tant que franchisé indépendant.\n\n"
        . "Notre ambition est de vous présenter notre concept, de répondre à vos questions et de vous accompagner à chaque étape de votre projet. Vous trouverez en pièces jointes quelques documents qui vous permettront de mieux découvrir notre enseigne et notre approche de la franchise.\n\n"
        . "Si le projet suscite votre intérêt et que vous souhaitez approfondir cette opportunité, nous vous invitons à compléter le formulaire ci-joint. Dès réception de celui-ci, nous reprendrons contact avec vous afin de convenir d’un premier échange.\n\n"
        . "👉 Compléter le formulaire : {formulaire}\n\n"
        . "{{acces}}"
        . "Nous vous remercions encore pour votre intérêt et nous réjouissons de pouvoir échanger prochainement avec vous.\n\n"
        . "Bien cordialement,\n\n"
        . "Pierre Boseret\n"
        . "Chercheur de Franchisés talentueux pour L’Atelier by…",
    'nl' => "Hallo {prenom},\n\n"
        . "Hartelijk dank voor uw interesse in onze bakkerijketen L’Atelier by….\n\n"
        . "We zouden u graag beter leren kennen en met u bespreken hoe we samen een ondernemersproject kunnen uitbouwen waarin u de hoofdrol speelt, als zelfstandig franchisenemer.\n\n"
        . "We willen u ons concept voorstellen, uw vragen beantwoorden en u bij elke stap van uw project begeleiden. In bijlage vindt u enkele documenten waarmee u onze keten en onze aanpak van franchising beter leert kennen.\n\n"
        . "Spreekt het project u aan en wilt u deze opportuniteit verder verkennen, dan nodigen we u uit om het bijgevoegde formulier in te vullen. Zodra we het ontvangen hebben, nemen we opnieuw contact met u op om een eerste gesprek in te plannen.\n\n"
        . "👉 Het formulier invullen: {formulaire}\n\n"
        . "{{acces}}"
        . "Nogmaals bedankt voor uw interesse. We kijken ernaar uit om binnenkort met u in gesprek te gaan.\n\n"
        . "Met vriendelijke groeten,\n\n"
        . "Pierre Boseret\n"
        . "Op zoek naar getalenteerde franchisenemers voor L’Atelier by…",
    'en' => "Hello {prenom},\n\n"
        . "Thank you for your interest in our bakery brand L’Atelier by….\n\n"
        . "We would be delighted to get to know you better and to discuss the possibility of building, together, an entrepreneurial project in which you would play the leading role, as an independent franchisee.\n\n"
        . "Our aim is to present our concept to you, answer your questions and support you at every stage of your project. Attached you will find a few documents to help you discover our brand and our approach to franchising.\n\n"
        . "If the project appeals to you and you would like to explore this opportunity further, we invite you to complete the enclosed form. As soon as we receive it, we will get back in touch with you to arrange a first conversation.\n\n"
        . "👉 Complete the form: {formulaire}\n\n"
        . "{{acces}}"
        . "Thank you once again for your interest; we look forward to speaking with you soon.\n\n"
        . "Kind regards,\n\n"
        . "Pierre Boseret\n"
        . "Seeking talented franchisees for L’Atelier by…",
];

/**
 * Reprise UNIQUE (drapeau `etape1_formulaire_2026_10`) : pose le texte
 * ci-dessus dans l'étape 1 (ancien corps gardé dans
 * `etape1_corps_avant_formulaire_2026_10`) et ses traductions (« ia », à
 * relire dans « 🌐 Traductions »). {acces_portail} gardé s'il y était. L'objet
 * ne change pas. Avance `state_rev` (write_state réécrit les étapes d'un bloc :
 * un onglet ouvert remettrait l'ancien texte).
 */
function crm_etape1_formulaire_2026_10(): void
{
    try {
        if (setting('etape1_formulaire_2026_10') === '1') return;
        $r = db()->query('SELECT id, email_body FROM crm_stages ORDER BY position LIMIT 1')->fetch();
        if (!$r) return;
        $avant = (string) ($r['email_body'] ?? '');
        $acces = strpos($avant, '{acces_portail}') !== false ? "{acces_portail}\n\n" : '';
        $fr = str_replace('{{acces}}', $acces, ETAPE1_FORM_2026_10['fr']);
        if (trim($avant) !== $fr) {
            if (setting('etape1_corps_avant_formulaire_2026_10') === null) setting_put('etape1_corps_avant_formulaire_2026_10', $avant);
            db()->prepare('UPDATE crm_stages SET email_body = ? WHERE id = ?')->execute([$fr, (int) $r['id']]);
            crm_bump_state_rev();
        }
        $pdo = db();
        foreach (['nl', 'en'] as $lang) {
            if (!tr_lookup($pdo, $fr, $lang)) tr_store($pdo, $fr, $lang, str_replace('{{acces}}', $acces, ETAPE1_FORM_2026_10[$lang]), 'ia', 'traduction fournie (oct. 2026)');
        }
        setting_put('etape1_formulaire_2026_10', '1');
        audit_log('stage1_email_form_2026_10', 'settings', 'Dossier reçu', ['acces_portail' => $acces !== '']);
    } catch (Throwable $e) { error_log('etape1_formulaire_2026_10: ' . $e->getMessage()); }
}

/**
 * SMS « Dossier reçu » en néerlandais (client, oct. 2026 : « traduis déjà les
 * SMS en néerlandais »). L'IA du serveur n'a pas pu le produire (crédit
 * Anthropic épuisé) : traduction FOURNIE, posée en « automatique » — à relire
 * dans Paramètres → Étapes du parcours → 2. Envois → SMS → « 🌐 Traductions ».
 * Rattachée au français TEL QU'IL EST en base (la même entrée de cache que
 * l'envoi), et seulement s'il dit encore la même chose (espaces, espaces
 * insécables et apostrophes près) ; une traduction existante n'est jamais
 * remplacée. Reprise UNIQUE (drapeau `sms_nl_2026_10`).
 */
const SMS_ETAPE1_2026_10 = [
    'fr' => "Bonjour {prenom}, votre candidature nous intéresse ! Indiquez-nous quand vous appeler : {formulaire} — Pierre & Loïc de l'Atelier by",
    'nl' => "Dag {prenom}, uw kandidatuur spreekt ons aan! Laat ons weten wanneer we u mogen bellen: {formulaire} — Pierre & Loïc van L'Atelier by",
];

/**
 * Le SMS du premier e-mail (« je viens de vous envoyer un e-mail », client,
 * oct. 2026 — maquette C), UNE fois : ses versions NL / EN écrites
 * (SMS_PREMIER_DEFAUT_TRAD, lib/sms.php) rejoignent le cache des traductions
 * — origine « ia », à relire (Paramètres → Intégrations → SMS → « 🌐
 * Traductions »), jamais par-dessus une existante ; l'ancien texte d'usine
 * resté tel quel en base (« Merci de votre intérêt… ») est vidé : le nouveau
 * vaut. Un texte écrit par l'équipe n'est pas touché.
 */
function crm_sms_premier_2026_10(): void
{
    try {
        if (setting('sms_premier_2026_10') === '1') return;
        $pdo = db();
        foreach (SMS_PREMIER_DEFAUT_TRAD as $l => $t) {
            if (!tr_lookup($pdo, SMS_PREMIER_DEFAUT, $l)) tr_store($pdo, SMS_PREMIER_DEFAUT, $l, $t, 'ia', 'traduction fournie (oct. 2026)');
        }
        if (trim((string) setting('sms_dossier_body')) === SMS_PREMIER_AVANT) setting_put('sms_dossier_body', '');
        setting_put('sms_premier_2026_10', '1');
    } catch (Throwable $e) { error_log('sms_premier_2026_10: ' . $e->getMessage()); }
}

function crm_sms_nl_2026_10(): void
{
    try {
        if (setting('sms_nl_2026_10') === '1') return;
        $plat = fn (string $t): string => mb_strtolower((string) preg_replace('/\s+/u', ' ', str_replace(["\u{00A0}", "\u{202F}", '’'], [' ', ' ', "'"], trim($t))));
        $pdo = db();
        foreach ($pdo->query('SELECT name, sms_body FROM crm_stages')->fetchAll() as $r) {
            $fr = trim((string) ($r['sms_body'] ?? ''));
            if ($fr === '' || $plat($fr) !== $plat(SMS_ETAPE1_2026_10['fr'])) continue;
            if (!tr_lookup($pdo, $fr, 'nl')) {
                tr_store($pdo, $fr, 'nl', SMS_ETAPE1_2026_10['nl'], 'ia', 'traduction fournie (oct. 2026)');
                audit_log('sms_nl_2026_10', 'settings', (string) $r['name'], null);
            }
        }
        setting_put('sms_nl_2026_10', '1');
    } catch (Throwable $e) { error_log('sms_nl_2026_10: ' . $e->getMessage()); }
}

/**
 * Dossier d'implantation en néerlandais (et en anglais) SANS dépendre de l'IA
 * (demande client, oct. 2026 : « une version néerlandophone des dossiers »).
 *
 * Les textes FIXES du dossier sont dans dossierLangue.ts ; les textes SAISIS
 * (postes du référentiel, lignes du catalogue, corps de métier, compte de
 * résultat, légendes de photos) passent par le cache crm_translations, que
 * l'IA remplit d'ordinaire — or le crédit Anthropic est épuisé en production :
 * le dossier « NL » sortait avec ses postes en français.
 *
 * Voici leur traduction, fournie une fois : les 82 textes relevés en
 * production le 12 oct. 2026 (diag-dossier-textes.php), plus ceux du
 * référentiel de départ. Origine « ia » (à relire dans « 🌐 Relire les
 * traductions » du dossier) ; on n'écrit QUE là où rien n'existe — une
 * traduction relue ou déjà produite n'est jamais touchée. La clé est le texte
 * français exact : un libellé renommé ensuite repassera par l'IA.
 * Vocabulaire aligné sur dossierLangue.ts (Belgique : omzet, MAR…).
 */
const DOSSIER_TRAD_2026_10 = [
    // Postes du référentiel
    'Honoraires & études' => ['Erelonen & studies', 'Fees & studies'],
    'Gros œuvre & second œuvre' => ['Ruwbouw & afwerking', 'Structural & finishing works'],
    'Électricité & éclairage' => ['Elektriciteit & verlichting', 'Electrical & lighting'],
    'Froid & conservation' => ['Koeling & bewaring', 'Refrigeration & storage'],
    'Matériel de production' => ['Productiemateriaal', 'Production equipment'],
    'Agencement & POS' => ['Winkelinrichting & kassasysteem', 'Shop fitting & POS'],
    'Enseigne & signalétique' => ['Uithangbord & signalisatie', 'Shop sign & signage'],
    "Droits de marque, d'entrée" => ['Merkrechten, instapvergoeding', 'Brand rights, entry fee'],
    'Droits de marque' => ['Merkrechten', 'Brand rights'],
    'Formation' => ['Opleiding', 'Training'],
    'Petit matériel & consommables' => ['Klein materiaal & verbruiksgoederen', 'Small equipment & consumables'],
    'Module AtelierCafé' => ['Module AtelierCafé', 'AtelierCafé module'],
    'Module Producteur Franchisé' => ['Module Producent-franchisenemer', 'Franchisee Producer module'],
    'Provision pour imprévus' => ['Provisie voor onvoorziene kosten', 'Contingency provision'],
    // Catalogue des postes
    'CashDro' => ['CashDro', 'CashDro'],
    'Comptoir & caisse' => ['Toonbank & kassa', 'Counter & till'],
    'Mobilier & présentation' => ['Meubilair & presentatie', 'Furniture & display'],
    'Système de caisse & POS' => ['Kassasysteem & POS', 'Till system & POS'],
    'Droit d’entrée' => ['Instapvergoeding', 'Entry fee'],
    "Droit d'entrée" => ['Instapvergoeding', 'Entry fee'],
    'Licence de marque & savoir-faire' => ['Merklicentie & knowhow', 'Brand licence & know-how'],
    'Assistance à l’ouverture' => ['Begeleiding bij de opening', 'Opening assistance'],
    'Tableau & alimentation 60 kVA' => ['Verdeelbord & aansluiting 60 kVA', 'Switchboard & 60 kVA supply'],
    'Câblage & prises' => ['Bekabeling & stopcontacten', 'Wiring & sockets'],
    'Éclairage boutique' => ['Winkelverlichting', 'Shop lighting'],
    'Courants faibles & réseau' => ['Zwakstroom & netwerk', 'Low-voltage systems & network'],
    'Enseigne de façade' => ['Gevelreclame', 'Façade sign'],
    'Signalétique intérieure' => ['Binnensignalisatie', 'Interior signage'],
    'Habillage de vitrine' => ['Etalagebekleding', 'Window dressing'],
    'Parcours de formation (option A)' => ['Opleidingstraject (optie A)', 'Training programme (option A)'],
    'Chambre froide positive' => ['Koelcel', 'Cold room'],
    'Chambre froide négative' => ['Vriescel', 'Freezer room'],
    'Vitrines réfrigérées' => ['Koeltoonbanken', 'Refrigerated display cases'],
    'Cellule de refroidissement' => ['Snelkoelcel', 'Blast chiller'],
    'Démolition & évacuation' => ['Afbraak & afvoer', 'Demolition & removal'],
    'Maçonnerie & percements' => ['Metselwerk & doorbraken', 'Masonry & openings'],
    'Chape & sols' => ['Chape & vloeren', 'Screed & floors'],
    'Cloisons & faux plafonds' => ['Scheidingswanden & valse plafonds', 'Partitions & suspended ceilings'],
    'Carrelage & faïence' => ['Vloer- & wandtegels', 'Floor & wall tiling'],
    'Plomberie & sanitaire' => ['Loodgieterij & sanitair', 'Plumbing & sanitary'],
    'HVAC & extraction' => ['HVAC & afzuiging', 'HVAC & extraction'],
    'Peinture & finitions' => ['Schilderwerken & afwerking', 'Painting & finishes'],
    'Architecte & permis' => ['Architect & vergunning', 'Architect & permit'],
    'Bureau d’études techniques' => ['Technisch studiebureau', 'Engineering consultancy'],
    'Coordination sécurité' => ['Veiligheidscoördinatie', 'Safety coordination'],
    'Études de sol & mesurage' => ['Bodemonderzoek & opmeting', 'Soil survey & measurement'],
    'Aménagement de la salle' => ['Inrichting van de zitruimte', 'Seating area fit-out'],
    'Machine espresso & moulins' => ['Espressomachine & molens', 'Espresso machine & grinders'],
    'Mobilier café' => ['Cafémeubilair', 'Café furniture'],
    'Vaisselle & petit équipement' => ['Servies & klein materiaal', 'Tableware & small equipment'],
    'Four supplémentaire' => ['Extra oven', 'Additional oven'],
    'Ligne de production complète' => ['Volledige productielijn', 'Complete production line'],
    'Armoires de pousse supplémentaires' => ['Extra rijskasten', 'Additional proofing cabinets'],
    'Aménagement labo étendu' => ['Uitgebreide inrichting van het atelier', 'Extended bakehouse fit-out'],
    'Petit matériel de vente' => ['Klein verkoopmateriaal', 'Small sales equipment'],
    'Consommables d’ouverture' => ['Verbruiksgoederen voor de opening', 'Opening consumables'],
    'Tenues & EPI' => ['Werkkledij & PBM', 'Uniforms & PPE'],
    'Four' => ['Oven', 'Oven'],
    'Four à soles' => ['Vloeroven', 'Deck oven'],
    'Pétrin & batteur' => ['Kneedmachine & mixer', 'Dough mixer & beater'],
    'Armoire de Fermentation' => ['Gistingskast', 'Fermentation cabinet'],
    'Armoires de pousse' => ['Rijskasten', 'Proofing cabinets'],
    'Laminoir' => ['Uitrolmachine', 'Dough sheeter'],
    'Tables inox & bacs' => ['Inox werktafels & bakken', 'Stainless steel tables & tubs'],
    'Petit équipement labo' => ['Klein ateliermateriaal', 'Small bakehouse equipment'],
    // Corps de métier
    'Agenceur & fournisseur POS' => ['Winkelinrichter & kassaleverancier', 'Shop fitter & POS supplier'],
    'Bureau d’études / architecte' => ['Studiebureau / architect', 'Engineering consultancy / architect'],
    'Électricien agréé' => ['Erkend elektricien', 'Certified electrician'],
    'Enseigniste' => ['Reclamebouwer', 'Sign maker'],
    'Entreprise générale' => ['Algemene aannemer', 'General contractor'],
    'Frigoriste' => ['Koeltechnicus', 'Refrigeration engineer'],
    // Légendes de photos
    'Visualisation Intérieur' => ['Visualisatie interieur', 'Interior visualisation'],
    // Compte de résultat
    'Matière première & Emballage' => ['Grondstoffen & verpakking', 'Raw materials & packaging'],
    'Matière première' => ['Grondstoffen', 'Raw materials'],
    'Emballage' => ['Verpakking', 'Packaging'],
    'Marge brute' => ['Brutomarge', 'Gross margin'],
    'Occupation' => ['Huisvesting', 'Occupancy'],
    'Loyer + charges locatives' => ['Huur + huurlasten', 'Rent + service charges'],
    'Fixe' => ['Vast', 'Fixed'],
    'Énergie (eau, gaz, électricité)' => ['Energie (water, gas, elektriciteit)', 'Energy (water, gas, electricity)'],
    "Groupement d'achat" => ['Aankoopgroepering', 'Purchasing group'],
    'Maintenance & nettoyage' => ['Onderhoud & schoonmaak', 'Maintenance & cleaning'],
    'Préventif et régulier' => ['Preventief en regelmatig', 'Preventive and regular'],
    'Assurances, licences, etc.' => ['Verzekeringen, vergunningen, enz.', 'Insurance, licences, etc.'],
    'Suivi des échéances' => ['Opvolging van de vervaldagen', 'Renewal dates monitored'],
    'Redevances de marque' => ['Merkvergoedingen', 'Brand fees'],
    'Royalties franchise & assistance' => ['Franchiseroyalty’s & begeleiding', 'Franchise royalties & support'],
    'Marketing national' => ['Nationale marketing', 'National marketing'],
    'Investissement' => ['Investering', 'Investment'],
    'Amortissements / leasing' => ['Afschrijvingen / leasing', 'Depreciation / leasing'],
    'Frais généraux' => ['Algemene kosten', 'Overheads'],
    'Autres (comptabilité, banque…)' => ['Overige (boekhouding, bank…)', 'Other (accounting, bank…)'],
    'Optimisation des prestataires' => ['Optimalisatie van de dienstverleners', 'Supplier optimisation'],
    'Disponible pour le gérant' => ['Beschikbaar voor de zaakvoerder', 'Available to the manager'],
    'Disponible pour rémunération' => ['Beschikbaar voor bezoldiging', 'Available for remuneration'],
    'Disponible pour rémunartion' => ['Beschikbaar voor bezoldiging', 'Available for remuneration'],
    'Résultat avant impôt' => ['Resultaat vóór belastingen', 'Profit before tax'],
];

function crm_dossier_trad_2026_10(): void
{
    try {
        if (setting('dossier_trad_2026_10') === '1') return;
        $pdo = db();
        $n = 0;
        foreach (DOSSIER_TRAD_2026_10 as $fr => [$nl, $en]) {
            foreach (['nl' => $nl, 'en' => $en] as $l => $txt) {
                if (tr_lookup($pdo, $fr, $l)) continue;
                tr_store($pdo, $fr, $l, $txt, 'ia', 'traduction fournie (oct. 2026)');
                $n++;
            }
        }
        if ($n) audit_log('dossier_trad_2026_10', 'settings', "$n traductions du dossier d'implantation", null);
        setting_put('dossier_trad_2026_10', '1');
    } catch (Throwable $e) { error_log('dossier_trad_2026_10: ' . $e->getMessage()); }
}

/**
 * Messages d'étape en néerlandais et en anglais SANS dépendre de l'IA
 * (client, oct. 2026 : « problème de traductions et néerlandais — fix it and
 * translate the template »). Crédit Anthropic épuisé : 24 dossiers ouverts
 * lisent le néerlandais, et seuls l'objet et l'e-mail de l'étape 1 avaient une
 * version NL — les e-mails des étapes 2 à 14 restaient bloqués (« pas de
 * français en silence ») ou partaient en français après réécriture à la main.
 *
 * Voici leur traduction, fournie une fois : noms des étapes, objets et corps
 * d'e-mail relevés en production le 20 oct. 2026 (diag-modeles-textes.php),
 * plus l'anglais du SMS de l'étape 1. Mêmes {variables}, intactes. Origine
 * « ia » (à relire dans Paramètres → Étapes du parcours → 2. Envois →
 * 🌐 Traductions) ; on n'écrit QUE là où rien n'existe, et seulement si le
 * texte français en base dit encore la même chose (comparaison à espaces,
 * apostrophes et casse près — la clé du cache est le texte EXACT de la base).
 * Un texte corrigé ensuite repassera par l'IA.
 */
const MODELES_TRAD_2026_10 = [
    // Noms des étapes ({etape}, espace candidat)
    'Dossier reçu' => ['Dossier ontvangen', 'Application received'],
    'Premier contact' => ['Eerste contact', 'First contact'],
    'Entretien découverte' => ['Kennismakingsgesprek', 'Discovery interview'],
    "Prise de contact pour la d'une journée d'immersion" => ['Contact voor de datum van een inleefdag', 'Contact to set the date of an immersion day'],
    'Immersion en boutique' => ['Inleefdag in de winkel', 'In-store immersion'],
    'Analyse & validation du dossier' => ['Analyse & goedkeuring van het dossier', 'File review & approval'],
    'DIP' => ['DIP', 'DIP'],
    'Bail' => ['Huurovereenkomst', 'Lease'],
    'Signature du contract' => ['Ondertekening van het contract', 'Contract signing'],
    'Montage financier' => ['Financieringsplan', 'Financing plan'],
    'Formation aux 3 métiers' => ['Opleiding in de 3 vakken', 'Training in the 3 trades'],
    'Journée Test & Examen Finaux' => ['Testdag & eindexamens', 'Test day & final exams'],
    'Soft Opening' => ['Soft opening', 'Soft opening'],
    'Ouverture de la boutique' => ['Opening van de winkel', 'Shop opening'],
    // Objets
    'Confirmons notre entretien téléphonique' => ['Bevestiging van ons telefoongesprek', 'Confirming our telephone conversation'],
    'Confirmation de votre entretien découverte' => ['Bevestiging van uw kennismakingsgesprek', 'Confirmation of your discovery interview'],
    "Confirmation de votre journée d'immersion en boutique" => ['Bevestiging van uw inleefdag in de winkel', 'Confirmation of your in-store immersion day'],
    "Votre programme d'immersion" => ['Uw inleefprogramma', 'Your immersion programme'],
    'Votre dossier est validé' => ['Uw dossier is goedgekeurd', 'Your application has been approved'],
    'Remise du DIP et du contrat de franchise' => ['Overhandiging van het DIP en het franchisecontract', 'Delivery of the DIP and the franchise agreement'],
    'Validation de votre montage financier' => ['Goedkeuring van uw financieringsplan', 'Approval of your financing plan'],
    'Votre planning de formation' => ['Uw opleidingsplanning', 'Your training schedule'],
    "Félicitations — préparons l'ouverture" => ['Proficiat — laten we de opening voorbereiden', "Congratulations — let's prepare the opening"],
    // Corps des e-mails
    "Bonjour {prenom},\n\nnous vous confirmons notre entretien téléphonique et nous aimerions vous rencontrer au siège pilote à {rdv_lieu}, le {rdv_date} à {rdv_heure}.\n\nÀ très vite,\n{representant}" => [
        "Hallo {prenom},\n\nWe bevestigen ons telefoongesprek en zouden u graag ontmoeten op onze pilootvestiging in {rdv_lieu}, op {rdv_date} om {rdv_heure}.\n\nTot heel binnenkort,\n{representant}",
        "Hello {prenom},\n\nWe are confirming our telephone conversation and would like to meet you at our pilot site in {rdv_lieu}, on {rdv_date} at {rdv_heure}.\n\nSee you very soon,\n{representant}"],
    "Bonjour {prenom},\n\nComme convenu lors de notre entretien à Corbais, nous vous confirmons votre journée d'immersion sur notre site de Corbais.\n\nVous serez accueilli(e) par {responsable_site}. Nous vous invitons à le/la contacter au {tel_responsable_site} ou par e-mail à {email_responsable_site} afin de convenir ensemble de la date et de l'heure de votre journée d'immersion.\n\nCordialement,\n\n{representant}" => [
        "Hallo {prenom},\n\nZoals afgesproken tijdens ons gesprek in Corbais, bevestigen we uw inleefdag op onze vestiging in Corbais.\n\nU wordt er ontvangen door {responsable_site}. Neem gerust contact met hem/haar op via {tel_responsable_site} of per e-mail via {email_responsable_site} om samen de datum en het uur van uw inleefdag af te spreken.\n\nMet vriendelijke groeten,\n\n{representant}",
        "Hello {prenom},\n\nAs agreed during our meeting in Corbais, we are confirming your immersion day at our Corbais site.\n\nYou will be welcomed by {responsable_site}. Please contact him/her on {tel_responsable_site} or by e-mail at {email_responsable_site} to agree together on the date and time of your immersion day.\n\nKind regards,\n\n{representant}"],
    "Bonjour {prenom},\n\nNous vous confirmons votre journée d'immersion.\n\nDate : {rdv_date}\nHeure : {rdv_heure}\nLieu : {rdv_lieu}\n\nVotre rendez-vous est fixé avec {responsable_site}, qui vous accueillera à votre arrivée.\n\nVous trouverez ci-joint le programme de votre immersion en boutique. Nous vous remercions de bien vouloir nous retourner la convention d'immersion signée avant votre premier jour.\n\nNous nous réjouissons de vous accueillir et vous souhaitons une excellente journée d'immersion.\n\nÀ bientôt,\n\nL'équipe L'Atelier By\n{representant}" => [
        "Hallo {prenom},\n\nWe bevestigen uw inleefdag.\n\nDatum:   {rdv_date}\nUur:       {rdv_heure}\nPlaats:   {rdv_lieu}\n\nUw afspraak is met {responsable_site}, die u bij uw aankomst zal ontvangen.\n\nIn bijlage vindt u het programma van uw inleefdag in de winkel. We vragen u vriendelijk om ons de ondertekende inleefovereenkomst terug te bezorgen vóór uw eerste dag.\n\nWe kijken ernaar uit u te verwelkomen en wensen u een uitstekende inleefdag.\n\nTot binnenkort,\n\nHet team van L'Atelier By\n{representant}",
        "Hello {prenom},\n\nWe are confirming your immersion day.\n\nDate:    {rdv_date}\nTime:    {rdv_heure}\nPlace:   {rdv_lieu}\n\nYour appointment is with {responsable_site}, who will welcome you on arrival.\n\nPlease find attached the programme for your in-store immersion. We kindly ask you to return the signed immersion agreement to us before your first day.\n\nWe look forward to welcoming you and wish you an excellent immersion day.\n\nSee you soon,\n\nThe L'Atelier By team\n{representant}"],
    "Bonjour {prenom},\n\nMerci pour votre journée d'immersion.\n\nPourriez-vous me contacter afin que nous puissions faire un débriefing ? Je reste bien entendu à votre disposition.\n\nÀ bientôt,\n\n{representant}" => [
        "Hallo {prenom},\n\nBedankt voor uw inleefdag.\n\nKunt u contact met mij opnemen, zodat we samen een evaluatiegesprek kunnen houden? Ik blijf uiteraard tot uw beschikking.\n\nTot binnenkort,\n\n{representant}",
        "Hello {prenom},\n\nThank you for your immersion day.\n\nCould you get in touch with me so that we can hold a debriefing? I remain, of course, at your disposal.\n\nSee you soon,\n\n{representant}"],
    "Bonjour {prenom},\n\nBonne nouvelle : votre dossier est validé ! Nous aimerions vous rencontrer. Répondez à cet e-mail pour convenir d'un créneau d'entretien.\n\nPierre Boseret — L'Atelier By" => [
        "Hallo {prenom},\n\nGoed nieuws: uw dossier is goedgekeurd! We zouden u graag ontmoeten. Antwoord op deze e-mail om een moment voor een gesprek af te spreken.\n\nPierre Boseret — L'Atelier By",
        "Hello {prenom},\n\nGood news: your application has been approved! We would like to meet you. Reply to this e-mail to arrange a time for a meeting.\n\nPierre Boseret — L'Atelier By"],
    "Bonjour {prenom},\n\nVeuillez trouver le Document d'Information Précontractuelle (DIP). Le délai légal de réflexion est de 1 mois avant la signature.\n\nL'équipe L'Atelier By" => [
        "Hallo {prenom},\n\nHierbij vindt u het precontractuele informatiedocument (DIP). De wettelijke bedenktermijn bedraagt 1 maand vóór de ondertekening.\n\nHet team van L'Atelier By",
        "Hello {prenom},\n\nPlease find enclosed the Pre-contractual Information Document (DIP). The legal reflection period is 1 month before signing.\n\nThe L'Atelier By team"],
    'Bonjour {prenom}, les annotiona dans le bails' => ['Hallo {prenom}, de opmerkingen in de huurovereenkomst', 'Hello {prenom}, the notes in the lease'],
    'Bonjour {prenom},' => ['Hallo {prenom},', 'Hello {prenom},'],
    "Bonjour {prenom},\n\nFélicitations, votre montage financier est validé. Nous pouvons avancer vers la signature du bail et la préparation de l'ouverture.\n\nL'équipe L'Atelier By" => [
        "Hallo {prenom},\n\nProficiat, uw financieringsplan is goedgekeurd. We kunnen nu verder naar de ondertekening van de huurovereenkomst en de voorbereiding van de opening.\n\nHet team van L'Atelier By",
        "Hello {prenom},\n\nCongratulations, your financing plan has been approved. We can now move on to signing the lease and preparing the opening.\n\nThe L'Atelier By team"],
    "Bonjour {prenom},\n\nVotre formation aux 3 métiers démarre bientôt. Vous trouverez le planning détaillé en pièce jointe.\n\nL'équipe formation" => [
        "Hallo {prenom},\n\nUw opleiding in de 3 vakken start binnenkort. In bijlage vindt u de gedetailleerde planning.\n\nHet opleidingsteam",
        "Hello {prenom},\n\nYour training in the 3 trades starts soon. Please find the detailed schedule attached.\n\nThe training team"],
    "Bonjour {prenom},\n\nLe grand jour approche ! Voici la checklist finale avant l'ouverture de votre boutique ({zone}).\n\nToute l'équipe L'Atelier By" => [
        "Hallo {prenom},\n\nDe grote dag komt eraan! Hier is de laatste checklist vóór de opening van uw winkel ({zone}).\n\nHet hele team van L'Atelier By",
        "Hello {prenom},\n\nThe big day is approaching! Here is the final checklist before the opening of your shop ({zone}).\n\nThe whole L'Atelier By team"],
    // SMS de l'étape 1 : le NL existe déjà (crm_sms_nl_2026_10), voici l'anglais.
    "Bonjour {prenom}, votre candidature nous intéresse ! Indiquez-nous quand vous appeler : {formulaire} — Pierre & Loïc de l'Atelier by" => [
        null,
        "Hello {prenom}, your application interests us! Let us know when to call you: {formulaire} — Pierre & Loïc from L'Atelier by"],
];

function crm_modeles_trad_2026_10(): void
{
    try {
        if (setting('modeles_trad_2026_10') === '1') return;
        // Comparaison à espaces, apostrophes et casse près : la base dit
        // « d’immersion » (apostrophe typographique) ou garde des espaces
        // d'alignement (« Date :    {rdv_date} ») ; la clé du cache, elle,
        // reste le texte EXACT de la base.
        $plat = fn (string $t): string => mb_strtolower((string) preg_replace('/\s+/u', ' ', str_replace(["\u{00A0}", "\u{202F}", '’'], [' ', ' ', "'"], trim($t))));
        // Comme le navigateur (String.trim) : les blancs Unicode autour aussi.
        $rogne = fn (string $t): string => (string) preg_replace('/^[\s\x{00A0}\x{202F}\x{FEFF}]+|[\s\x{00A0}\x{202F}\x{FEFF}]+$/u', '', $t);
        $par = [];
        foreach (MODELES_TRAD_2026_10 as $fr => $tr) $par[$plat($fr)] = $tr;
        $pdo = db();
        $n = 0;
        $rows = $pdo->query('SELECT * FROM crm_stages')->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            // Le nom tel quel (l'aperçu l'envoie sans le rogner) ; les textes
            // rognés, comme l'envoi les traduit.
            $textes = [(string) ($r['name'] ?? '')];
            foreach (['email_subject', 'email_body', 'sms_body', 'remind_subject', 'remind_body'] as $col) $textes[] = $rogne((string) ($r[$col] ?? ''));
            foreach ($textes as $fr) {
                if (trim($fr) === '' || !isset($par[$plat($fr)])) continue;
                [$nl, $en] = $par[$plat($fr)];
                foreach (['nl' => $nl, 'en' => $en] as $l => $txt) {
                    if ($txt === null || tr_lookup($pdo, $fr, $l)) continue;
                    tr_store($pdo, $fr, $l, $txt, 'ia', 'traduction fournie (oct. 2026)');
                    $n++;
                }
            }
        }
        if ($n) audit_log('modeles_trad_2026_10', 'settings', "$n traductions des messages d'étape", null);
        setting_put('modeles_trad_2026_10', '1');
    } catch (Throwable $e) { error_log('modeles_trad_2026_10: ' . $e->getMessage()); }
}

/**
 * Reprise UNIQUE des campagnes « Publicité » (réglage JSON `ad_campaigns` :
 * nom, prestataire, montant, emplacements cochés PAR LIBELLÉ) dans
 * `crm_campaigns`, la seule liste désormais.
 *
 * Il y avait deux listes de campagnes : celle-ci, qui alimentait le total
 * des coûts de recrutement, et « Campagnes marketing », où l'on rattache les
 * candidats (coût par lead). La même campagne s'y saisissait deux fois, avec
 * deux montants qui finissaient par différer.
 *
 * Règles : montant → coût pub., prestataire → plateforme, libellés →
 * emplacements (libellé exact « ville — lieu » ou ville seule ; un libellé
 * qui ne correspond à rien est perdu pour la répartition, pas pour le
 * montant). Une campagne de MÊME NOM déjà présente n'est pas dupliquée : on
 * la complète (coût s'il était à 0, plateforme vide, emplacements ajoutés) —
 * jamais deux fois la même dépense. Idempotent (`ad_campaigns_merged`), et
 * le réglage d'origine est gardé tel quel en base, en sauvegarde.
 */
function campaigns_absorb_ad(): void
{
    try {
        if (setting('ad_campaigns_merged') === '1') return;
        $raw = setting('ad_campaigns');
        $ads = $raw ? json_decode($raw, true) : null;
        if (!is_array($ads) || !$ads) { setting_put('ad_campaigns_merged', '1'); return; }
        $norm = static fn(string $x): string => mb_strtolower(trim(preg_replace('/\s*[—–-]\s*$/u', '', trim($x))));
        $lieux = [];
        foreach (db()->query('SELECT id, city, spot FROM cd_opportunities')->fetchAll() as $o) {
            $city = trim((string) $o['city']); $spot = trim((string) ($o['spot'] ?? ''));
            $lieux[$norm($spot !== '' ? "$city — $spot" : $city)] ??= (int) $o['id'];
            $lieux[$norm($city)] ??= (int) $o['id'];
        }
        $pos = (int) db()->query('SELECT COALESCE(MAX(position),0) FROM crm_campaigns')->fetchColumn();
        foreach ($ads as $a) {
            if (!is_array($a)) continue;
            $name = mb_substr(trim((string) ($a['name'] ?? '')), 0, 160);
            if ($name === '') continue;
            $amount = max(0, (float) ($a['amount'] ?? 0));
            $provider = mb_substr(trim((string) ($a['provider'] ?? '')), 0, 80);
            $ids = [];
            foreach ((array) ($a['zones'] ?? []) as $z) { $k = $norm((string) $z); if (isset($lieux[$k])) $ids[$lieux[$k]] = true; }
            $st = db()->prepare('SELECT * FROM crm_campaigns WHERE archived = 0 AND LOWER(TRIM(name)) = ? LIMIT 1');
            $st->execute([mb_strtolower($name)]);
            $deja = $st->fetch();
            if ($deja) {
                $cid = (int) $deja['id'];
                db()->prepare('UPDATE crm_campaigns SET spend = IF(spend = 0, ?, spend), platform = IF(platform = \'\', ?, platform) WHERE id = ?')
                    ->execute([$amount, $provider, $cid]);
                $tous = array_fill_keys(campaign_emplacement_ids($cid), true) + $ids;
                campaign_set_emplacements($cid, array_keys($tous));
            } else {
                db()->prepare('INSERT INTO crm_campaigns (position,name,ctype,platform,spend,created_by) VALUES (?,?,?,?,?,?)')
                    ->execute([++$pos, $name, '', $provider, $amount, 'Reprise « Publicité »']);
                campaign_set_emplacements((int) db()->lastInsertId(), array_keys($ids));
            }
        }
        setting_put('ad_campaigns_merged', '1');
    } catch (Throwable $e) { /* on retentera au passage suivant */ }
}

/** Remplace les emplacements d'une campagne (ids validés contre cd_opportunities). */
function campaign_set_emplacements(int $campaignId, array $ids): void
{
    $clean = [];
    foreach ($ids as $v) { $id = campaign_emplacement_or_null($v); if ($id !== null) $clean[$id] = true; }
    try {
        db()->prepare('DELETE FROM crm_campaign_emplacements WHERE campaign_id = ?')->execute([$campaignId]);
        $ins = db()->prepare('INSERT IGNORE INTO crm_campaign_emplacements (campaign_id, emplacement_id) VALUES (?,?)');
        foreach (array_keys($clean) as $id) $ins->execute([$campaignId, $id]);
        // Compat : la colonne historique garde le premier lien (ou NULL).
        $first = array_key_first($clean);
        db()->prepare('UPDATE crm_campaigns SET emplacement_id = ? WHERE id = ?')->execute([$first ?? null, $campaignId]);
    } catch (Throwable $e) { /* best-effort */ }
}

/** Id d'emplacement validé (existe dans cd_opportunities), sinon null. */
function campaign_emplacement_or_null($v): ?int
{
    if ($v === null || $v === '' ) return null;
    $id = (int) $v;
    if ($id <= 0) return null;
    try {
        $ok = db()->query('SELECT id FROM cd_opportunities WHERE id = ' . $id)->fetchColumn();
        return $ok ? $id : null;
    } catch (Throwable $e) { return null; }
}

/**
 * L'ID de campagne Facebook envoyé par POST/PUT /campaigns (`metaCampaignId`).
 * Chiffres seuls — les espaces d'un copier-coller depuis Ads Manager tombent —,
 * '' ou null = effacé, clé absente = conservé (`meta` = false).
 *
 * Un ID déjà relié à une AUTRE campagne active est refusé (409) :
 * fl_meta_campagne() prendrait la première venue, et les leads changeraient
 * d'emplacement sans que rien ne le dise. Le cas courant : la campagne créée
 * par le premier lead (« Recrutement Namur — oct. ») alors que l'équipe avait
 * déjà la sienne (« Lancement Namur »). Si l'autre ne porte rien de saisi
 * (campaign_absorbable), le refus propose de la REPRENDRE ici — le corps
 * renvoyé avec `absorbCampaignId` = son id passe, et `absorb` la nomme. La
 * supprimer, le geste qui vient à l'esprit, détachait ses leads de toute
 * campagne : ils ne rejoignaient plus jamais son emplacement.
 *
 * @return array{meta: string|null|false, absorb: int}
 */
function campaign_meta_from_body(array $b, int $selfId): array
{
    if (!array_key_exists('metaCampaignId', $b)) return ['meta' => false, 'absorb' => 0];
    $v = (string) preg_replace('/\s+/u', '', (string) ($b['metaCampaignId'] ?? ''));
    if ($v === '') return ['meta' => null, 'absorb' => 0];
    if (!preg_match('/^\d{1,40}$/', $v)) {
        out(['error' => 'meta_campaign_invalid', 'message' => "L'ID de campagne Facebook ne contient que des chiffres (Ads Manager → colonne « ID de la campagne »)."], 422);
    }
    $st = db()->prepare('SELECT id, name, spend FROM crm_campaigns WHERE archived = 0 AND meta_campaign_id = ? AND id <> ? LIMIT 1');
    $st->execute([$v, $selfId]);
    $autre = $st->fetch();
    if (!$autre) return ['meta' => $v, 'absorb' => 0];
    $aid = (int) $autre['id'];
    $reprenable = campaign_absorbable($autre);
    if ($reprenable && (int) ($b['absorbCampaignId'] ?? 0) === $aid) return ['meta' => $v, 'absorb' => $aid];
    $n = (int) db()->query('SELECT COUNT(*) FROM crm_candidates WHERE campaign_id = ' . $aid)->fetchColumn();
    $nom = (string) $autre['name'];
    $leads = $n . ' lead' . ($n > 1 ? 's' : '');
    out(['error' => 'meta_campaign_taken',
        'message' => $reprenable
            ? "Cet ID de campagne Facebook est déjà celui de « $nom » ($leads, sans coût ni magasin : sans doute créée par son premier lead). « Reprendre ses leads ici » les rattache à cette campagne-ci et retire « $nom ». Ne la supprimez pas : ses leads seraient détachés de toute campagne."
            : "Cet ID de campagne Facebook est déjà relié à « $nom » ($leads), qui porte un coût ou des magasins : complétez plutôt celle-là. La supprimer détacherait ses leads de toute campagne.",
        'conflict' => ['id' => $aid, 'name' => $nom, 'leads' => $n, 'absorbable' => $reprenable]], 409);
}

/**
 * Une campagne ne se reprend dans une autre que si elle ne porte rien de
 * saisi — ni coût, ni magasin : celle que crée le premier lead d'une campagne
 * Facebook (fl_meta_campagne). Un coût ou un magasin, c'est l'équipe qui les a
 * posés : on ne les fond pas d'office, c'est elle qui complète la bonne.
 */
function campaign_absorbable(array $c): bool
{
    if ((float) ($c['spend'] ?? 0) > 0) return false;
    try {
        $st = db()->prepare('SELECT 1 FROM crm_campaign_emplacements WHERE campaign_id = ? LIMIT 1');
        $st->execute([(int) $c['id']]);
        return !$st->fetchColumn();
    } catch (Throwable $e) { return false; }
}

/**
 * Reprend la campagne $autre dans $id : ses leads (campaign_id) passent ici,
 * elle est archivée comme par « Supprimer » (historique gardé) et perd son ID
 * Facebook — fl_meta_campagne() ne la retrouve plus.
 *
 * @return list<int> les fiches reprises
 */
function campaign_absorb(int $id, int $autre): array
{
    $st = db()->prepare('SELECT id FROM crm_candidates WHERE campaign_id = ?');
    $st->execute([$autre]);
    $ids = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    db()->prepare('UPDATE crm_candidates SET campaign_id = ? WHERE campaign_id = ?')->execute([$id, $autre]);
    db()->prepare('UPDATE crm_campaigns SET archived = 1, meta_campaign_id = NULL WHERE id = ?')->execute([$autre]);
    // campaign_id vit dans une table /state (voir DELETE /campaigns).
    if ($ids) crm_bump_state_rev();
    audit_log('campaign_absorbed', 'campaign', (string) $id, ['from' => $autre, 'candidates' => count($ids)]);
    return $ids;
}

/** Emplacements ACTIFS d'une campagne (ids triés) : ceux qui peuvent accueillir ses leads. */
function campaign_active_emplacement_ids(int $campaignId): array
{
    try {
        $st = db()->prepare('SELECT o.id FROM crm_campaign_emplacements ce
                               JOIN cd_opportunities o ON o.id = ce.emplacement_id
                              WHERE ce.campaign_id = ? AND o.archived = 0 ORDER BY o.id');
        $st->execute([$campaignId]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    } catch (Throwable $e) { return []; }
}

/**
 * Un souhait d'emplacement (réponse au formulaire, ou ville du profil Meta)
 * désigne-t-il ce libellé ? Les trois règles de fl_meta_zone() (API de la
 * page franchise) : nom complet, ville (avant « — »), début du nom en mot
 * entier — « Ath » ne désigne pas « Athus ». Un code postal en tête
 * (« 5000 Namur », la ville du profil) est retiré.
 */
function campaign_wish_designates(string $souhait, string $libelle): bool
{
    $norm = fn (string $s): string => trim((string) preg_replace(['/\s*[—–-]\s*/u', '/\s+/u'], [' - ', ' '], str_replace('_', ' ', mb_strtolower($s))));
    $r = $norm((string) preg_replace('/^\s*\d{4,5}\s+/u', '', $souhait));
    if ($r === '') return false;
    $nom = $norm($libelle);
    return $nom === $r
        || $norm(explode(' — ', $libelle, 2)[0]) === $r
        || (mb_strlen($r) >= 3 && preg_match('/^' . preg_quote($r, '/') . '(?=$|[ -])/u', $nom) === 1);
}

/**
 * Les leads DÉJÀ reçus d'une campagne rejoignent son emplacement — appelée
 * seulement quand un enregistrement change leur sort (voir PUT /campaigns) :
 * la campagne devient celle d'UN emplacement, ou elle reprend les leads d'une
 * autre ($seulement = ceux-là). Plusieurs emplacements : rien, la campagne ne
 * tranche pas.
 *
 * On n'écrit que les certaines. Ne bougent que les fiches :
 *  · arrivées d'elles-mêmes (lead_at, pas is_manual) — une fiche encodée par
 *    l'équipe « à décider à l'appel » l'a été exprès ;
 *  · ouvertes, sans opp_id, encore « En attente » ou sans localisation ;
 *  · dont aucun souhait (fl_leads.zone_wish : réponse au formulaire ou ville
 *    du profil) ne désigne un AUTRE lieu sans désigner celui-ci. « Namur »
 *    répondu à une campagne de Waterloo reste « à trancher » : la règle de
 *    fl_meta_traiter, jamais contre ce que la personne a dit. Sans savoir si
 *    le souhait était une réponse ou la ville du profil, on le traite comme
 *    une réponse. Souhaits illisibles : la fiche reste où elle est.
 * Celles qui restent sont NOMMÉES (`laisses`), jamais écartées en silence.
 *
 * @param list<int>|null $seulement null = tous les leads de la campagne
 * @return array{emplacement: string, rattaches: list<string>, laisses: list<string>}
 */
function campaign_route_leads(int $campaignId, ?array $seulement = null): array
{
    $vide = ['emplacement' => '', 'rattaches' => [], 'laisses' => []];
    if ($seulement === []) return $vide;
    try {
        $st = db()->prepare('SELECT o.id, o.city, o.spot FROM crm_campaign_emplacements ce
                               JOIN cd_opportunities o ON o.id = ce.emplacement_id
                              WHERE ce.campaign_id = ? AND o.archived = 0');
        $st->execute([$campaignId]);
        $opps = $st->fetchAll();
        if (count($opps) !== 1) return $vide;
        $oppId = (int) $opps[0]['id'];
        // Même libellé que la page franchise (fl_opp_nom) : « Ville — lieu ».
        $libelle = fn (string $ville, string $lieu): string => trim(trim($ville) . ' — ' . trim($lieu), ' —');
        $label = $libelle((string) $opps[0]['city'], (string) $opps[0]['spot']);
        $st = db()->prepare('SELECT name FROM crm_campaigns WHERE id = ?');
        $st->execute([$campaignId]);
        $campagne = (string) $st->fetchColumn();

        // Les autres lieux qu'un souhait peut désigner : tous les emplacements
        // actifs, publiés ou non, et les implantations « prospect » que la
        // page franchise propose aussi (landing_zones).
        $autres = [];
        foreach (db()->query('SELECT id, city, spot FROM cd_opportunities WHERE archived = 0')->fetchAll() as $o) {
            if ((int) $o['id'] !== $oppId) $autres[] = $libelle((string) $o['city'], (string) $o['spot']);
        }
        try {
            foreach (db()->query("SELECT crm_loc_ville, crm_loc_nom FROM crm_loc
                                   WHERE LOWER(crm_loc_statut) = 'prospect' AND (crm_loc_opp_id IS NULL OR crm_loc_opp_id <> $oppId)")->fetchAll() as $r) {
                $v = trim((string) $r['crm_loc_ville']);
                $n = trim((string) $r['crm_loc_nom']);
                $autres[] = $v !== '' && $n !== '' && $n !== $v ? "$v — $n" : ($v !== '' ? $v : $n);
            }
        } catch (Throwable $e) { /* pas d'implantations : les emplacements suffisent */ }
        $autres = array_values(array_filter($autres, fn (string $x): bool => $x !== ''));

        $sql = "SELECT id, name, email FROM crm_candidates
                 WHERE campaign_id = ? AND closed = 0 AND opp_id IS NULL
                   AND lead_at IS NOT NULL AND is_manual = 0
                   AND (zone IS NULL OR TRIM(zone) = '' OR zone = 'En attente')";
        if ($seulement !== null) $sql .= ' AND id IN (' . implode(',', array_map('intval', $seulement)) . ')';
        $st = db()->prepare($sql . ' ORDER BY id');
        $st->execute([$campaignId]);
        $fiches = $st->fetchAll();
        if (!$fiches) return ['emplacement' => $label] + $vide;

        $souhaits = db()->prepare("SELECT zone_wish FROM fl_leads WHERE email = ? AND zone_wish IS NOT NULL AND TRIM(zone_wish) <> ''");
        $maj = db()->prepare('UPDATE crm_candidates SET opp_id = ?, zone = ? WHERE id = ? AND opp_id IS NULL');
        // Le portail affiche aussi la localisation : même libellé, s'il attendait encore.
        $portail = db()->prepare("UPDATE cd_candidates SET zone = ? WHERE email = ? AND zone = 'En attente'");
        // Note en tête du fil (position 0, les autres descendent d'un cran) :
        // l'emplacement de la fiche change, elle dit pourquoi.
        $decale = db()->prepare('UPDATE crm_notes SET position = position + 1 WHERE candidate_id = ?');
        $note = db()->prepare('INSERT INTO crm_notes (candidate_id,position,body,is_private,author,date_label) VALUES (?,0,?,0,?,?)');
        $auteur = mb_substr((string) (crm_current_user()['name'] ?? '') ?: 'Campagnes', 0, 160);
        $texte = "Rattaché à $label : seul magasin de sa campagne « $campagne » (Paramètres → Campagnes).";
        $rattaches = $laisses = [];
        foreach ($fiches as $c) {
            $nom = (string) $c['name'];
            $email = strtolower(trim((string) $c['email']));
            $ailleurs = false;
            try {
                $souhaits->execute([$email]);
                foreach ($souhaits->fetchAll(PDO::FETCH_COLUMN) as $s) {
                    if (campaign_wish_designates((string) $s, $label)) continue;
                    foreach ($autres as $a) if (campaign_wish_designates((string) $s, $a)) { $ailleurs = true; break 2; }
                }
            } catch (Throwable $e) { $ailleurs = true; }
            if ($ailleurs) { $laisses[] = $nom; continue; }
            $maj->execute([$oppId, $label, (int) $c['id']]);
            if ($maj->rowCount() === 0) continue;
            $rattaches[] = $nom;
            try {
                $decale->execute([(int) $c['id']]);
                $note->execute([(int) $c['id'], $texte, $auteur, tr_date(time(), 'fr', false)]);
            } catch (Throwable $e) { error_log('campaign route note: ' . $e->getMessage()); }
            if ($email !== '') {
                try { $portail->execute([$label, $email]); } catch (Throwable $e) { /* portail absent : sans gravité */ }
            }
        }
        if ($rattaches) {
            // opp_id et les notes vivent dans /state : sans ce bump, un onglet
            // ouvert renverrait `oppId: null` à sa prochaine sauvegarde.
            crm_bump_state_rev();
            audit_log('campaign_leads_routed', 'campaign', (string) $campaignId, ['oppId' => $oppId, 'emplacement' => $label, 'candidates' => $rattaches, 'left' => $laisses]);
        }
        return ['emplacement' => $label, 'rattaches' => $rattaches, 'laisses' => $laisses];
    } catch (Throwable $e) {
        error_log('campaign route: ' . $e->getMessage());
        return $vide;
    }
}

/**
 * Après un enregistrement de campagne : les leads déjà reçus ne bougent que
 * si CET enregistrement change leur sort — la campagne devient celle d'UN
 * emplacement (aucun, plusieurs ou un autre avant) : tous ses leads en attente
 * sont revus ; elle vient de reprendre ceux d'une autre : ceux-là seulement.
 * L'écran renvoie toutes les campagnes à chaque « Enregistrer » : modifier le
 * coût de l'une ne doit déplacer personne.
 *
 * @param list<int> $avant emplacements actifs avant l'enregistrement
 * @param list<int> $repris fiches reprises d'une autre campagne
 */
function campaign_route_after_save(int $id, array $avant, array $repris): array
{
    $apres = campaign_active_emplacement_ids($id);
    if (count($apres) !== 1) return ['emplacement' => '', 'rattaches' => [], 'laisses' => []];
    return campaign_route_leads($id, $apres !== $avant ? null : $repris);
}

/* =====================================================================
 *  Géographie — géocodage (Nominatim/OSM, avec cache), provinces belges,
 *  distances à vol d'oiseau (Haversine). Base de l'analyse de localisation.
 * ===================================================================== */
function geo_ensure_cache(): void
{
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        db()->exec('CREATE TABLE IF NOT EXISTS crm_geo_cache (
            id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            query      VARCHAR(190) NOT NULL,
            lat        DECIMAL(9,6) NULL,
            lng        DECIMAL(9,6) NULL,
            ok         TINYINT(1)   NOT NULL DEFAULT 0,
            created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY uq_geo_query (query)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
    } catch (Throwable $e) { /* dégradation propre */ }
}

/**
 * Géocode une requête (cache d'abord ; sinon Nominatim, 1 requête/seconde max,
 * User-Agent identifiant l'app comme demandé par la politique OSM). Rend
 * ['lat','lng'] ou null. $live autorise (ou non) l'appel réseau : les vues
 * passent un budget de géocodages neufs par requête pour rester réactives.
 */
function geo_lookup(string $q, bool $live, ?bool &$wasLive = null, ?bool &$panne = null): ?array
{
    static $lastLive = 0.0;
    $wasLive = false;
    $panne = false;
    $q = mb_substr(trim(preg_replace('/\s+/', ' ', $q)), 0, 190);
    if ($q === '') return null;
    geo_ensure_cache();
    try {
        $st = db()->prepare('SELECT lat, lng, ok FROM crm_geo_cache WHERE query = ?');
        $st->execute([$q]);
        if ($r = $st->fetch()) {
            return ((int) $r['ok'] === 1 && $r['lat'] !== null) ? ['lat' => (float) $r['lat'], 'lng' => (float) $r['lng']] : null;
        }
    } catch (Throwable $e) { return null; }
    if (!$live) return null;
    $wasLive = true;
    // Politesse Nominatim : au plus une requête réseau par seconde.
    $wait = 1.05 - (microtime(true) - $lastLive);
    if ($wait > 0) usleep((int) ($wait * 1000000));
    $lastLive = microtime(true);
    // NOMINATIM_BASE : faux serveur pour les tests locaux (comme META_GRAPH_BASE).
    $url = rtrim(getenv('NOMINATIM_BASE') ?: 'https://nominatim.openstreetmap.org', '/') . '/search?format=json&limit=1&countrycodes=be&q=' . rawurlencode($q);
    $ctx = stream_context_create(['http' => ['timeout' => 6, 'header' => "User-Agent: AtelierBy-CRM/1.0 (recrutement@atelierby.be)\r\n"]]);
    $lat = null; $lng = null; $ok = 0;
    try {
        $raw = @file_get_contents($url, false, $ctx);
        $d = $raw ? json_decode($raw, true) : null;
        // Réseau coupé ou réponse illisible : RIEN en cache — mémoriser « pas
        // trouvé » ici rendrait l'adresse introuvable pour toujours.
        if (!is_array($d)) { $panne = true; return null; }
        if (isset($d[0]['lat'], $d[0]['lon'])) { $lat = (float) $d[0]['lat']; $lng = (float) $d[0]['lon']; $ok = 1; }
    } catch (Throwable $e) { $panne = true; return null; }
    try {
        db()->prepare('INSERT IGNORE INTO crm_geo_cache (query, lat, lng, ok) VALUES (?,?,?,?)')->execute([$q, $lat, $lng, $ok]);
    } catch (Throwable $e) { /* cache best-effort */ }
    return $ok ? ['lat' => $lat, 'lng' => $lng] : null;
}

/**
 * Consultants d'une étape (crm_stages.owner_ids) : JSON ou tableau → ids
 * entiers positifs, uniques, dix au plus. Tout le reste est ignoré.
 */
function crm_stage_owner_ids($v): array
{
    if (is_string($v)) $v = json_decode($v, true);
    if (!is_array($v)) return [];
    $ids = [];
    foreach ($v as $x) {
        $n = is_numeric($x) ? (int) $x : 0;
        if ($n > 0 && !in_array($n, $ids, true)) $ids[] = $n;
        if (count($ids) >= 10) break;
    }
    return $ids;
}

/* ---- La feuille du parcours (client, oct. 2026 : « LE SITE ») -------------
 * Chaque étape porte ses CASES À COCHER (« jalons ») — mail d'invitation,
 * date de la visite, présent ou annulé, résumé, documents remis, verrou… —
 * et peut imposer un DÉLAI MINIMUM avant sa validation (le mois légal entre
 * la remise du DIP et la signature). La fiche coche d'elle-même ce que le CRM
 * sait déjà (e-mail parti, rendez-vous posé, questionnaire rempli) ; le reste
 * se coche à la main, avec la date et le nom de qui l'a coché. */
const JALON_TYPES = ['case', 'mail', 'rdv', 'presence', 'resume', 'remis', 'montant', 'formulaire', 'immersion'];

/** Clé d'une case : [a-z0-9], 12 caractères au plus (stable : l'état coché s'y rattache). */
function crm_jalon_cle($v): string
{
    return substr(preg_replace('/[^a-z0-9]/', '', strtolower((string) $v)) ?? '', 0, 12);
}

/** Cases d'une étape (crm_stages.jalons) : [{k, label, type, requis}], vingt au plus. */
function crm_stage_jalons($v): array
{
    if (is_string($v)) $v = json_decode($v, true);
    if (!is_array($v)) return [];
    $out = []; $vus = [];
    foreach ($v as $j) {
        if (!is_array($j) || count($out) >= 20) continue;
        $k = crm_jalon_cle($j['k'] ?? '');
        $label = trim(mb_substr((string) ($j['label'] ?? ''), 0, 120));
        if ($k === '' || $label === '' || isset($vus[$k])) continue;
        $vus[$k] = true;
        $out[] = ['k' => $k, 'label' => $label,
                  'type' => in_array($j['type'] ?? '', JALON_TYPES, true) ? (string) $j['type'] : 'case',
                  'requis' => !empty($j['requis'])];
    }
    return $out;
}

/** Délai minimum avant validation : nombre (null = aucun) et unité (jours | mois). */
function crm_stage_delai($n, $unite): array
{
    $n = is_numeric($n) ? (int) $n : 0;
    return [$n > 0 ? min(365, $n) : null, $unite === 'mois' ? 'mois' : 'jours'];
}

/** JSON d'une table indexée par étape : objet forcé, clés triées — deux états
 *  identiques s'écrivent à l'identique (write_state compare les fiches). */
function crm_json_etapes(array $a): ?string
{
    if (!$a) return null;
    ksort($a, SORT_NUMERIC);
    return json_encode($a, JSON_UNESCAPED_UNICODE | JSON_FORCE_OBJECT) ?: null;
}

/** Date de validation de chaque étape franchie : {idx: 'Y-m-d H:i:s'}. */
function crm_cand_stage_dates($v): array
{
    if (is_string($v)) $v = json_decode($v, true);
    if (!is_array($v)) return [];
    $out = [];
    foreach ($v as $i => $d) {
        if (!is_numeric($i) || (int) $i < 0 || (int) $i > 99) continue;
        $d = crm_datetime_or_null(is_string($d) ? $d : '');
        if ($d !== null) $out[(int) $i] = strlen($d) === 16 ? $d . ':00' : $d;
    }
    return $out;
}

/** Cases cochées à la main : {idx: {k: {at, par?, mot?, valeur?}}}. */
function crm_cand_jalons($v): array
{
    if (is_string($v)) $v = json_decode($v, true);
    if (!is_array($v)) return [];
    $out = [];
    foreach ($v as $i => $parEtape) {
        if (!is_numeric($i) || (int) $i < 0 || (int) $i > 99 || !is_array($parEtape)) continue;
        $e = [];
        foreach ($parEtape as $k => $j) {
            $k = crm_jalon_cle($k);
            if ($k === '' || !is_array($j) || count($e) >= 20) continue;
            $at = crm_datetime_or_null(is_string($j['at'] ?? null) ? $j['at'] : '');
            if ($at === null) continue;
            $x = ['at' => strlen($at) === 16 ? $at . ':00' : $at];
            foreach (['par' => 160, 'mot' => 1000, 'valeur' => 60] as $f => $max) {
                $s = trim(mb_substr((string) ($j[$f] ?? ''), 0, $max));
                if ($s !== '') $x[$f] = $s;
            }
            ksort($x);
            $e[$k] = $x;
        }
        if ($e) { ksort($e); $out[(int) $i] = $e; }
    }
    return $out;
}

/** Lecture pour le navigateur : toujours un OBJET (jamais une liste JSON). */
function crm_json_objet(?string $raw): object
{
    $d = $raw ? json_decode($raw) : null;
    return is_object($d) ? $d : new stdClass();
}

/**
 * Pose UNE fois les cases de la feuille du client sur les étapes existantes,
 * reconnues à leur NOM — les étapes elles-mêmes ne changent pas (client :
 * « ne pas changer les étapes, celles qui sont encodées restent »). Une étape
 * qui a déjà des cases n'est pas touchée ; un délai déjà réglé non plus.
 * Seul le verrou (finances, capacité terrain) bloque la validation : c'est le
 * sens de « à ce point, on a verrouillé ». Tout se modifie ensuite dans
 * Paramètres → Étapes du parcours → l'étape → « À cocher ».
 */
function crm_jalons_feuille_2026_10(): void
{
    try {
        if (setting('jalons_feuille_2026_10') === '1') return;
        $pdo = db();
        $rows = $pdo->query('SELECT id, position, name, jalons, delai_min FROM crm_stages ORDER BY position')->fetchAll();
        $j = static fn(string $label, string $type = 'case', bool $requis = false): array => ['label' => $label, 'type' => $type, 'requis' => $requis];
        $verrou = [$j('Les finances du franchisé — verrouillées', 'case', true), $j("Sa capacité / volonté d'affronter le terrain", 'case', true)];
        $regles = [
            ['/\bdossier recu\b/', [$j('Premier mail envoyé (avec la checklist à remplir)', 'mail')]],
            ['/\banalyse\b/', [$j('Checklist remplie — document complété renvoyé', 'formulaire'), $j('Il nous a rappelés — conversation')]],
            ['/\bquestionnaire\b/', [$j('Questionnaire rempli', 'formulaire')]],
            ['/\b(decouverte|visite)\b/', [$j("Mail d'invitation", 'mail'), $j('Date de la visite', 'rdv'), $j('Présent / annulé', 'presence'),
                                            $j("Résumé de l'entretien", 'resume'), $j("Documents remis par l'Atelier : BP", 'remis')]],
            ['/\bimmersion\b/', [$j("Mail d'invitation", 'mail'), $j("Date de l'immersion", 'rdv'), $j("Résumé de l'immersion", 'resume'),
                                 $j('Feedback avec le candidat'), $j('Feedback des formateurs', 'immersion')]],
            ['/\bconjoint\b/', $verrou],
            ['/\bdip\b/', [$j('Rendez-vous pour parcourir le DIP ensemble', 'rdv'), $j('DIP remis', 'remis')]],
            ['/\bsignature\b/', [$j("Droit d'entrée versé", 'montant')]],
            ['/\b(montage|financ\w*)\b/', [$j('Rencontre avec le comptable'), $j('Banque — accord')]],
            ['/\bbail\b/', [$j('Local trouvé ou attribué'), $j('Bail signé'), $j('Accords')]],
            ['/\bformation\b/', [$j('Check-list de formation')]],
        ];
        $plan = []; $nom = []; $verrouPose = false;
        foreach ($rows as $r) {
            $p = (int) $r['position'];
            $nom[$p] = zone_key((string) $r['name']);
            foreach ($regles as [$re, $cases]) {
                if (!preg_match($re, $nom[$p])) continue;
                $plan[$p] = $cases;
                if ($cases === $verrou) $verrouPose = true;
                break;
            }
        }
        // Pas d'« entretien conjoint » : le verrou va sur l'étape qui précède le DIP.
        if (!$verrouPose) {
            foreach ($nom as $p => $n) {
                if (!preg_match('/\bdip\b/', $n)) continue;
                if (isset($nom[$p - 1])) $plan[$p - 1] = array_merge($plan[$p - 1] ?? [], $verrou);
                break;
            }
        }
        $upd = $pdo->prepare('UPDATE crm_stages SET jalons = ? WHERE id = ?');
        $delai = $pdo->prepare("UPDATE crm_stages SET delai_min = 1, delai_unite = 'mois' WHERE id = ? AND delai_min IS NULL");
        $n = 0;
        foreach ($rows as $r) {
            $p = (int) $r['position'];
            if (preg_match('/\bsignature\b/', $nom[$p] ?? '')) { $delai->execute([(int) $r['id']]); $n += $delai->rowCount(); }
            if (empty($plan[$p]) || crm_stage_jalons($r['jalons'] ?? null)) continue;
            $cases = [];
            foreach ($plan[$p] as $i => $c) $cases[] = ['k' => 'f' . ($i + 1)] + $c;
            $upd->execute([json_encode(crm_stage_jalons($cases), JSON_UNESCAPED_UNICODE), (int) $r['id']]);
            $n++;
        }
        if ($n) { audit_log('jalons_feuille_2026_10', 'stage', "$n étape(s) : cases de la feuille du parcours", null); crm_bump_state_rev(); }
        setting_put('jalons_feuille_2026_10', '1');
    } catch (Throwable $e) { error_log('jalons_feuille_2026_10: ' . $e->getMessage()); }
}

/**
 * Correctif UNIQUE de la reprise des cases (constaté en production le
 * 14/10/2026, étapes réelles : 1 Dossier reçu · 2 Premier contact ·
 * 3 Entretien découverte · 4 Prise de contact pour la date d'une journée
 * d'immersion · 5 Immersion · 6 Analyse & validation · 7 DIP · 8 Bail ·
 * 9 Signature…) :
 *  - le délai d'un mois de la signature partait de l'étape précédente (Bail) :
 *    il part désormais du DIP (`delai_depuis`) ;
 *  - « Checklist remplie / Il nous a rappelés » (la feuille : le candidat
 *    renvoie son document et rappelle) étaient tombées sur « Analyse &
 *    validation » : elles vont à « Premier contact », le verrou reste ;
 *  - « Prise de contact … immersion » ne garde que l'invitation et la date,
 *    « Immersion en boutique » le résumé et les retours.
 * Une étape n'est touchée que si ses cases sont EXACTEMENT celles de la
 * reprise (jamais par-dessus une modification du client).
 */
function crm_jalons_correctif_2026_10(): void
{
    try {
        if (setting('jalons_correctif_2026_10') === '1') return;
        $pdo = db();
        $rows = $pdo->query('SELECT id, position, name, jalons, delai_min, delai_depuis FROM crm_stages ORDER BY position')->fetchAll();
        $sig = static fn(array $j): string => implode('|', array_map(fn ($x) => $x['type'] . ':' . $x['label'], $j));
        $j = static fn(string $label, string $type = 'case', bool $requis = false): array => ['label' => $label, 'type' => $type, 'requis' => $requis];
        $avecCles = static function (array $cases): array { $o = []; foreach ($cases as $i => $c) $o[] = ['k' => 'f' . ($i + 1)] + $c; return crm_stage_jalons($o); };
        $ana = [$j('Checklist remplie — document complété renvoyé', 'formulaire'), $j('Il nous a rappelés — conversation')];
        $imm = [$j("Mail d'invitation", 'mail'), $j("Date de l'immersion", 'rdv'), $j("Résumé de l'immersion", 'resume'),
                $j('Feedback avec le candidat'), $j('Feedback des formateurs', 'immersion')];
        $sigAna = $sig($ana); $sigImm = $sig($imm);
        $upd = $pdo->prepare('UPDATE crm_stages SET jalons = ? WHERE id = ?');
        $n = 0; $premier = null; $priseImm = null; $dip = null;
        foreach ($rows as $r) {
            $p = (int) $r['position']; $nom = zone_key((string) $r['name']);
            $cases = crm_stage_jalons($r['jalons'] ?? null);
            if ($premier === null && preg_match('/\bpremier contact\b/', $nom) && !$cases) {
                $upd->execute([json_encode($avecCles($ana), JSON_UNESCAPED_UNICODE), (int) $r['id']]); $n++; $premier = $p;
            }
            if (preg_match('/\bprise de contact\b/', $nom) && preg_match('/\bimmersion\b/', $nom) && $sig($cases) === $sigImm) {
                $upd->execute([json_encode($avecCles([$j("Mail d'invitation à la journée d'immersion", 'mail'), $j("Date de la journée d'immersion", 'rdv')]), JSON_UNESCAPED_UNICODE), (int) $r['id']]); $n++; $priseImm = $p;
            } elseif ($priseImm !== null && $p === $priseImm + 1 && $sig($cases) === $sigImm) {
                $upd->execute([json_encode(array_slice($cases, 2), JSON_UNESCAPED_UNICODE), (int) $r['id']]); $n++;
            }
            if ($premier !== null && $p > $premier && preg_match('/\banalyse\b/', $nom) && count($cases) > 2 && $sig(array_slice($cases, 0, 2)) === $sigAna) {
                $upd->execute([json_encode(array_values(array_slice($cases, 2)), JSON_UNESCAPED_UNICODE), (int) $r['id']]); $n++;
            }
            if (preg_match('/\bdip\b/', $nom)) $dip = $p;
            // Signature : le délai part du DIP quand une autre étape s'intercale.
            if (preg_match('/\bsignature\b/', $nom) && $r['delai_min'] !== null && $r['delai_depuis'] === null && $dip !== null && $dip < $p - 1) {
                $pdo->prepare('UPDATE crm_stages SET delai_depuis = ? WHERE id = ?')->execute([$dip, (int) $r['id']]); $n++;
            }
        }
        if ($n) { audit_log('jalons_correctif_2026_10', 'stage', "$n correction(s) des cases / du délai", null); crm_bump_state_rev(); }
        setting_put('jalons_correctif_2026_10', '1');
    } catch (Throwable $e) { error_log('jalons_correctif_2026_10: ' . $e->getMessage()); }
}

/**
 * Badge abricot « Nouveau » retiré de TOUS les dossiers, une fois (client,
 * oct. 2026 : « retire tout le badge Nouveau, one shot — on a moitié importé,
 * moitié enregistré à la main ») : les fiches importées en silence et celles
 * encodées à la main n'avaient reçu aucun e-mail et s'affichaient toutes
 * « Nouveau ». Chaque fiche existante reçoit `nouveau_retire` ; un lead arrivé
 * APRÈS (nouvelle fiche, ou nouvelle demande qui avance lead_at) le reprend
 * jusqu'à son premier e-mail. Le motif « À appeler » n'est pas touché.
 */
function crm_nouveau_raz_2026_10(): void
{
    try {
        if (setting('nouveau_raz_2026_10') === '1') return;
        // Jamais avant l'arrivée de la fiche elle-même : une heure du navigateur
        // en avance sur celle de la base ne doit pas laisser passer un dossier.
        $n = db()->exec('UPDATE crm_candidates SET nouveau_retire = GREATEST(NOW(), COALESCE(lead_at, NOW()), COALESCE(created_at, NOW()))
                         WHERE nouveau_retire IS NULL');
        audit_log('nouveau_raz_2026_10', 'candidate', "badge « Nouveau » retiré de $n fiche(s)", null);
        if ($n) crm_bump_state_rev();
        setting_put('nouveau_raz_2026_10', '1');
    } catch (Throwable $e) { error_log('nouveau_raz_2026_10: ' . $e->getMessage()); }
}

/**
 * Arrêt UNE fois, sans e-mail, des fiches nées des formulaires Meta
 * « RECRUTEMENT B2B HALLE » (FR et NL) — client, 27 oct. 2026 : « oui » à
 * « faut-il arrêter sans e-mail les 13 candidats venus de ces formulaires ? ».
 * Ces formulaires ne sont pas validés (Leads → « Formulaires à valider ») : ce
 * ne sont pas des candidats franchisés, mais ils étaient devenus des fiches
 * avant la règle « formulaire non validé = pas de candidat ».
 *
 * Prudence : seulement les fiches OUVERTES trouvées par l'e-mail d'un lead de
 * ces formulaires, et encore NON validés. Une fiche est laissée (et comptée) si
 * elle est arrivée aussi par un autre chemin (page franchise, autre formulaire
 * Meta VALIDÉ), si un consultant l'a fait avancer (étape > 1) ou si elle est
 * retenue pour un emplacement. Pour chaque arrêtée : motif, note, date, auteur
 * « Arrêt groupé » et la note « Arrêt parcours » au fil, comme le geste de la
 * fiche « Arrêter sans e-mail ». Rien n'est envoyé. Révision avancée sous le
 * même verrou que `write_state` : un onglet ouvert recharge au lieu de rouvrir
 * ces dossiers. Bilan (sans nom) dans `arret_b2b_halle_2026_10_bilan`.
 */
const ARRET_B2B_HALLE_MOTIF = 'Formulaire « Recrutement B2B Halle » (hors franchise)';
function crm_arret_b2b_halle_2026_10(): void
{
    try {
        if (setting('arret_b2b_halle_2026_10') === '1') return;
        $pdo = db();
        if (!$pdo->query("SHOW TABLES LIKE 'fl_meta_leads'")->fetch()) { setting_put('arret_b2b_halle_2026_10', '1'); return; }
        $valides = json_decode((string) (setting('meta_forms') ?? ''), true);
        $valides = is_array($valides) ? $valides : [];
        $leads = $pdo->query("SELECT form_id, form_name, LOWER(TRIM(email)) AS em FROM fl_meta_leads
                               WHERE UPPER(form_name) LIKE 'RECRUTEMENT B2B HALLE%' AND email IS NOT NULL AND TRIM(email) <> ''")->fetchAll();
        $emails = [];
        $formsVises = [];
        foreach ($leads as $l) {
            $fid = (string) $l['form_id'];
            $formsVises[$fid] = (string) $l['form_name'];
            if ($fid !== '' && isset($valides[$fid])) continue;   // validé entre-temps : ce sont des candidats voulus
            $emails[(string) $l['em']] = (string) $l['form_name'];
        }
        $bilan = ['formulaires' => count($formsVises), 'leads' => count($leads), 'adresses' => count($emails),
                  'arretes' => 0, 'deja_arretes' => 0, 'sans_fiche' => 0, 'autre_chemin' => 0, 'avances' => 0, 'retenus' => 0];
        $motif = ARRET_B2B_HALLE_MOTIF;
        $mois = ['janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
        $date = (int) date('j') . ' ' . $mois[(int) date('n') - 1] . ' ' . date('Y');
        if ($emails) {
            // Autre chemin = la page franchise, ou un AUTRE formulaire Meta validé
            // (ou sans n° : traité avant la règle). Un second formulaire de
            // recrutement, non validé lui non plus, n'en fait pas un candidat.
            $autresMeta = $pdo->prepare("SELECT COALESCE(form_id, '') FROM fl_meta_leads WHERE LOWER(TRIM(email)) = ? AND UPPER(COALESCE(form_name, '')) NOT LIKE 'RECRUTEMENT B2B HALLE%' AND status <> 'efface'");
            $page = $pdo->prepare("SELECT COUNT(*) FROM fl_leads WHERE LOWER(TRIM(email)) = ? AND source = 'franchise-landing'");
            $fiches = $pdo->prepare('SELECT id, name, stage_idx, closed, auto_archived FROM crm_candidates WHERE LOWER(TRIM(email)) = ?');
            $retenu = $pdo->prepare('SELECT COUNT(*) FROM cd_opportunities WHERE assigned_candidate_id = ?');
            $pdo->beginTransaction();
            try {
                $lock = $pdo->prepare('SELECT svalue FROM crm_settings WHERE skey = ? FOR UPDATE');
                $lock->execute(['state_rev']);
                $maj = $pdo->prepare('UPDATE crm_candidates SET closed = 1, closure_reason = ?, closure_note = ?, closed_date = ?,
                                             closed_stage_idx = stage_idx, closed_by = ?, waiting = 0 WHERE id = ? AND closed = 0');
                $note = $pdo->prepare("INSERT INTO crm_messages (prospect, direction, channel, subject, body, status, tags, created_by)
                                       VALUES (?, 'sortant', 'note', ?, ?, 'envoye', 'Arrêt parcours', 'Arrêt groupé')");
                foreach ($emails as $em => $formName) {
                    $fiches->execute([$em]);
                    $rows = $fiches->fetchAll();
                    if (!$rows) { $bilan['sans_fiche']++; continue; }
                    $page->execute([$em]);
                    $ailleurs = (int) $page->fetchColumn() > 0;
                    $autresMeta->execute([$em]);
                    foreach ($autresMeta->fetchAll(PDO::FETCH_COLUMN) as $fid) if ($fid === '' || isset($valides[(string) $fid])) $ailleurs = true;
                    foreach ($rows as $c) {
                        if ((int) $c['closed'] === 1) { $bilan['deja_arretes']++; continue; }
                        if ($ailleurs) { $bilan['autre_chemin']++; continue; }
                        if ((int) $c['stage_idx'] > 0) { $bilan['avances']++; continue; }
                        try { $retenu->execute([(int) $c['id']]); if ((int) $retenu->fetchColumn() > 0) { $bilan['retenus']++; continue; } } catch (Throwable $e) { /* pas de table : personne n'est retenu */ }
                        $texte = "Lead du formulaire Meta « $formName », non validé (pas un candidat franchisé). Arrêté sans e-mail, en groupe, à la demande du client (27/10/2026). Réouvrable depuis la fiche.";
                        $maj->execute([$motif, $texte, $date, 'Arrêt groupé', (int) $c['id']]);
                        if ($maj->rowCount()) {
                            $note->execute([(string) $c['name'], "Parcours arrêté — $motif", $texte]);
                            $bilan['arretes']++;
                        }
                    }
                }
                if ($bilan['arretes']) $pdo->exec("UPDATE crm_settings SET svalue = CAST(svalue AS UNSIGNED) + 1 WHERE skey = 'state_rev'");
                $pdo->commit();
            } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        }
        setting_put('arret_b2b_halle_2026_10_bilan', json_encode($bilan + ['at' => date('Y-m-d H:i:s')], JSON_UNESCAPED_UNICODE));
        audit_log('arret_b2b_halle_2026_10', 'candidate', "{$bilan['arretes']} dossier(s) arrêté(s) sans e-mail", $bilan);
        setting_put('arret_b2b_halle_2026_10', '1');
    } catch (Throwable $e) { error_log('arret_b2b_halle_2026_10: ' . $e->getMessage()); }
}

/** Province belge d'après le code postal (déterministe, aucune API). */
function be_province(string $zip): string
{
    $n = (int) preg_replace('/\D/', '', $zip);
    // Fusion de 2025 : Zwijndrecht/Burcht (2070) rejoint Beveren-Kruibeke-
    // Zwijndrecht, en Flandre-Orientale. Seule exception aux tranches dans la
    // liste bpost — la même que lit le CRM (cpBelgique.data.ts).
    if ($n === 2070) return 'Flandre-Orientale';
    if ($n >= 1000 && $n <= 1299) return 'Bruxelles-Capitale';
    if ($n >= 1300 && $n <= 1499) return 'Brabant wallon';
    if (($n >= 1500 && $n <= 1999) || ($n >= 3000 && $n <= 3499)) return 'Brabant flamand';
    if ($n >= 2000 && $n <= 2999) return 'Anvers';
    if ($n >= 3500 && $n <= 3999) return 'Limbourg';
    if ($n >= 4000 && $n <= 4999) return 'Liège';
    if ($n >= 5000 && $n <= 5999) return 'Namur';
    if (($n >= 6000 && $n <= 6599) || ($n >= 7000 && $n <= 7999)) return 'Hainaut';
    if ($n >= 6600 && $n <= 6999) return 'Luxembourg';
    if ($n >= 8000 && $n <= 8999) return 'Flandre-Occidentale';
    if ($n >= 9000 && $n <= 9999) return 'Flandre-Orientale';
    return 'Inconnue';
}

/** Distance à vol d'oiseau (km) — formule de Haversine. */
function geo_distance_km(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $R = 6371.0;
    $dLat = deg2rad($lat2 - $lat1); $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return $R * 2 * atan2(sqrt($a), sqrt(1 - $a));
}

/**
 * Les requêtes à essayer pour situer un emplacement — PAR LE CODE POSTAL
 * d'abord (demande client, oct. 2026) : « 1480, Belgique », la requête même qui
 * situe les candidats dans l'analyse de campagne (cache partagé). Puis code
 * postal + ville ; et seulement sans résultat : la ville (qui peut être une
 * province : « VLAAMS BRABANT », « Province d'Anvers », écrite aussi avec des
 * traits d'union), enfin l'adresse.
 */
function opp_geo_requetes(string $city, string $zip, string $spot): array
{
    $city = trim(preg_replace('/^\s*province\s+d[eu\'’]?\s*/iu', '', $city));
    $zip = trim(preg_replace('/\s+/', '', $zip)); $spot = trim($spot);
    $q = [];
    if ($zip !== '') $q[] = $zip . ', Belgique';
    if ($zip !== '' && $city !== '') $q[] = $zip . ' ' . $city . ', Belgique';
    if ($city !== '') $q[] = $city . ', Belgique';
    if (preg_match('/\s/', $city)) $q[] = preg_replace('/\s+/', '-', $city) . ', Belgique';
    if ($spot !== '') $q[] = implode(', ', array_filter([$spot, trim($zip . ' ' . $city)])) . ', Belgique';
    return array_values(array_unique($q));
}

/**
 * Position d'un emplacement (cache d'abord) ; $budget = appels réseau encore
 * permis. $complet = toutes les requêtes ont été tranchées (cache ou réseau) :
 * faux quand le budget a manqué — « pas trouvé » ne veut alors rien dire.
 */
function opp_geo_trouver(string $city, string $zip, string $spot, int &$budget, ?bool &$complet = null, ?bool &$panne = null): ?array
{
    $complet = true;
    $panne = false;
    foreach (opp_geo_requetes($city, $zip, $spot) as $q) {
        $vivant = false; $coupe = false;
        $pos = geo_lookup($q, $budget > 0, $vivant, $coupe);
        if ($vivant) $budget--;
        if ($pos) return $pos;
        // Réseau coupé : on ne sait rien, et inutile d'insister sur ce passage.
        if ($coupe) { $complet = false; $panne = true; return null; }
        // Ni en cache ni appelée (budget épuisé) : la question reste ouverte.
        if (!$vivant && $budget <= 0 && !geo_en_cache($q)) $complet = false;
    }
    return null;
}

/** Cette requête a-t-elle déjà une réponse en cache (trouvée ou non) ? */
function geo_en_cache(string $q): bool
{
    $q = mb_substr(trim(preg_replace('/\s+/', ' ', $q)), 0, 190);
    try {
        $st = db()->prepare('SELECT 1 FROM crm_geo_cache WHERE query = ?');
        $st->execute([$q]);
        return (bool) $st->fetchColumn();
    } catch (Throwable $e) { return false; }
}

/**
 * Situe sur la carte les emplacements sans coordonnées (OpenStreetMap /
 * Nominatim, sans clé — la recherche Google de « Gérer les emplacements »
 * demande une clé que tout le monde n'a pas) et ENREGISTRE lat/lng : la carte
 * du CRM et celle de la page franchise en profitent. Jamais par-dessus des
 * coordonnées saisies. Budgeté (Nominatim : 1 requête/s) : `pending` > 0 → le
 * navigateur rappelle.
 */
function opp_geocoder(int $budget = 8): array
{
    if (!opp_has_map_columns()) return ['ok' => false, 'error' => 'no_columns', 'trouves' => [], 'introuvables' => [], 'pending' => 0];
    $rows = db()->query('SELECT id, city, spot, postal_code FROM cd_opportunities WHERE (lat IS NULL OR lng IS NULL) AND (archived = 0 OR assigned_candidate_id IS NOT NULL) ORDER BY id')->fetchAll();
    $trouves = []; $introuvables = []; $pending = 0; $pannes = 0;
    foreach ($rows as $o) {
        $nom = trim((string) $o['city'] . ((string) $o['spot'] !== '' ? ' — ' . $o['spot'] : ''));
        $complet = true; $panne = false;
        $pos = opp_geo_trouver((string) $o['city'], (string) ($o['postal_code'] ?? ''), (string) $o['spot'], $budget, $complet, $panne);
        if ($panne) { $pannes++; break; }               // le service ne répond pas : on s'arrête là
        if ($pos) {
            db()->prepare('UPDATE cd_opportunities SET lat = ?, lng = ? WHERE id = ? AND (lat IS NULL OR lng IS NULL)')
                ->execute([round($pos['lat'], 6), round($pos['lng'], 6), (int) $o['id']]);
            $trouves[] = ['id' => (int) $o['id'], 'name' => $nom, 'lat' => $pos['lat'], 'lng' => $pos['lng']];
        } elseif (!$complet) {
            $pending++;                                  // budget épuisé avant d'avoir tout essayé
        } else {
            $introuvables[] = $nom;
        }
    }
    if ($trouves) audit_log('opportunities_geocoded', 'opportunity', '', ['n' => count($trouves)]);
    // Service muet : dit comme tel (le navigateur ne relance pas, et personne ne
    // croit à des codes postaux faux).
    if ($pannes && !$trouves) return ['ok' => false, 'error' => 'reseau', 'trouves' => [], 'introuvables' => [], 'pending' => 0];
    return ['ok' => true, 'trouves' => $trouves, 'introuvables' => $introuvables, 'pending' => $pannes ? 1 : $pending];
}

function campaign_row(array $r): array
{
    return [
        'id'        => (int) $r['id'],
        'position'  => (int) ($r['position'] ?? 0),
        'name'      => (string) $r['name'],
        'ctype'     => (string) ($r['ctype'] ?? ''),
        'platform'  => (string) ($r['platform'] ?? ''),
        'startDate' => $r['start_date'] ?: '',
        'endDate'   => $r['end_date'] ?: '',
        'spend'     => (float) ($r['spend'] ?? 0),
        'emplacementId' => isset($r['emplacement_id']) && $r['emplacement_id'] !== null ? (int) $r['emplacement_id'] : null,
        'emplacementIds' => campaign_emplacement_ids((int) $r['id']),
        'metaCampaignId' => (string) ($r['meta_campaign_id'] ?? ''),
        'createdBy' => (string) ($r['created_by'] ?? ''),
        'createdAt' => (string) ($r['created_at'] ?? ''),
    ];
}

/** Métadonnées des annexes d'un modèle (sans le binaire). */
function template_files_for(int $templateId): array
{
    ensure_template_files_table();
    $st = db()->prepare('SELECT id, name, file_path, mime, created_at FROM crm_template_files WHERE template_id = ? ORDER BY position, id');
    $st->execute([$templateId]);
    return array_map(fn ($f) => [
        'id'      => (int) $f['id'],
        'name'    => (string) $f['name'],
        'fileUrl' => (string) $f['file_path'],
        'mime'    => $f['mime'],
        'createdAt' => $f['created_at'],
    ], $st->fetchAll());
}

/** Annexes d'un modèle prêtes à joindre (binaire), avec préfixe optionnel du nom. */
function template_annex_files(int $templateId, string $prefix = ''): array
{
    ensure_template_files_table();
    ensure_upload_fallback_schema();
    $out = [];
    $st = db()->prepare('SELECT id, name, file_path, mime, data FROM crm_template_files WHERE template_id = ? ORDER BY position, id');
    $st->execute([$templateId]);
    foreach ($st->fetchAll() as $f) {
        $data = contenu_annexe($f, 'template-files');
        if ($data === '') continue;
        $name = trim((string) ($f['name'] ?? '')) ?: 'annexe';
        $ext = pathinfo((string) ($f['file_path'] ?: $name), PATHINFO_EXTENSION);
        if ($ext && !preg_match('/\.' . preg_quote($ext, '/') . '$/i', $name)) $name .= '.' . $ext;
        $out[] = ['filename' => ($prefix ? $prefix . ' — ' : '') . $name, 'mime' => (string) ($f['mime'] ?: 'application/octet-stream'), 'data' => $data, 'key' => 'tf:' . (int) $f['id']];
    }
    return $out;
}

/** Téléverse une annexe rattachée à un modèle. Renvoie l'id inséré. */
function template_file_upload(array $b): int
{
    ensure_template_files_table();
    $templateId = (int) ($b['templateId'] ?? 0);
    if ($templateId <= 0) out(['error' => 'template_required', 'detail' => 'Enregistrez le modèle avant d\'y ajouter des annexes.'], 422);
    if (empty($_FILES['file'])) {
        $len = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
        if ($len > 0 && empty($_POST) && empty($_FILES)) {
            out(['error' => 'too_large', 'detail' =>
                'Le fichier dépasse la limite du serveur (post_max_size = ' . (ini_get('post_max_size') ?: '?')
                . ', upload_max_filesize = ' . (ini_get('upload_max_filesize') ?: '?') . ').'], 413);
        }
        out(['error' => 'no_file', 'detail' => 'Aucun fichier reçu par le serveur.'], 422);
    }
    $f = $_FILES['file'];
    $code = (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($code !== UPLOAD_ERR_OK) {
        $tooBig = in_array($code, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
        out(['error' => $tooBig ? 'too_large' : 'upload_failed', 'detail' => upload_error_detail($code)], $tooBig ? 413 : 422);
    }
    $ext = strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION));
    $allowed = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp', 'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
    if (!isset($allowed[$ext])) out(['error' => 'bad_type', 'detail' => 'Type non accepté (' . ($ext ?: 'inconnu') . '). Formats : PDF, JPG, PNG, WEBP, DOCX.'], 422);
    if ((int) $f['size'] > 25 * 1024 * 1024) out(['error' => 'too_large', 'detail' => 'Fichier supérieur à 25 Mo.'], 413);
    $range = ranger_fichier_upload($f, 'template-files', $ext);
    $enBase = $range['path'] === '' && $range['data'] !== null;
    if ($range['path'] === '' && $range['data'] === null) {
        out(['error' => 'save_failed', 'detail' => "Le fichier n'a pas pu être lu à la réception."], 500);
    }
    if ($enBase && !upload_data_col('crm_template_files')) {
        out(['error' => 'no_storage', 'detail' => "Le dossier d'upload n'est pas inscriptible ET la colonne de secours en base n'a pas pu être créée (privilège ALTER manquant). Ouvrez /crm/api/uploads/diag pour le détail."], 500);
    }
    $web = $range['path'];
    $label = mb_substr(trim((string) ($b['name'] ?? ($f['name'] ?? 'Annexe'))), 0, 200) ?: 'Annexe';
    $pos = (int) (db()->query('SELECT COALESCE(MAX(position),-1)+1 FROM crm_template_files WHERE template_id = ' . $templateId)->fetchColumn() ?: 0);
    if ($enBase && !preg_match('/\.' . preg_quote($ext, '/') . '$/i', $label)) $label .= '.' . $ext;
    try {
        if ($enBase) {
            db()->prepare('INSERT INTO crm_template_files (template_id, name, file_path, mime, position, data) VALUES (?,?,?,?,?,?)')
                ->execute([$templateId, $label, '', $allowed[$ext], $pos, $range['data']]);
        } else {
            db()->prepare('INSERT INTO crm_template_files (template_id, name, file_path, mime, position) VALUES (?,?,?,?,?)')
                ->execute([$templateId, $label, $web, $allowed[$ext], $pos]);
        }
    } catch (Throwable $e) {
        out(['error' => 'db_failed', 'detail' => "Enregistrement en base refusé : " . $e->getMessage()], 500);
    }
    return (int) db()->lastInsertId();
}

function msgs_all(array $q): array
{
    backfill_incoming_prospects();
    $where = [];
    $args = [];
    if (!empty($q['prospect'])) { $where[] = 'prospect = ?'; $args[] = (string) $q['prospect']; }
    // Par défaut on cache les messages masqués ; ?hidden=1 pour ne montrer QUE les masqués.
    $where[] = (isset($q['hidden']) && $q['hidden'] === '1') ? 'hidden = 1' : 'hidden = 0';
    // Sans candidat précisé, c'est TOUTE la messagerie qui partait — corps des
    // messages compris, du premier au dernier. Un mégaoctet et plus sur le
    // réseau à chaque ouverture, pour un écran qui n'affiche que le haut de la
    // pile. On borne aux plus RÉCENTS (donc tri descendant), puis on rétablit
    // l'ordre chronologique attendu par l'écran. Le fil d'un candidat, lui,
    // reste entier : un dossier tient largement.
    $sql = 'SELECT * FROM crm_messages WHERE ' . implode(' AND ', $where);
    if (empty($q['prospect'])) {
        $limit = max(1, min(2000, (int) ($q['limit'] ?? 400)));
        $sql .= ' ORDER BY created_at DESC, id DESC LIMIT ' . $limit;
    } else {
        $sql .= ' ORDER BY created_at ASC, id ASC';
    }
    $st = db()->prepare($sql);
    $st->execute($args);
    $rows = $st->fetchAll();
    if (empty($q['prospect'])) $rows = array_reverse($rows);
    return array_map('msg_row', $rows);
}

/** Compose/log a message; sends the e-mail when channel=email & direction=sortant. */
/** Marque laissée à la place d'un secret dans le journal de la messagerie. */
const MSG_SECRET_MASK = '••••••••';

function msg_create(array $b, ?string $user): array
{
    $direction = in_array($b['direction'] ?? '', ['sortant', 'entrant'], true) ? $b['direction'] : 'sortant';
    $channel   = in_array($b['channel'] ?? '', ['email', 'note'], true) ? $b['channel'] : 'email';
    $body = (string) ($b['body'] ?? '');
    if (trim($body) === '') out(['error' => 'body_required'], 422);
    $to       = isset($b['to']) ? trim((string) $b['to']) : '';
    $subject  = isset($b['subject']) ? mb_substr(trim((string) $b['subject']), 0, 255) : '';
    $prospect = isset($b['prospect']) && $b['prospect'] !== '' ? mb_substr((string) $b['prospect'], 0, 200) : null;
    // Langue du destinataire : celle transmise, sinon celle de la fiche du
    // candidat. Elle habille l'e-mail (pied, boutons) ; le corps arrive déjà
    // dans la bonne langue.
    $lang = isset($b['lang']) ? tr_lang($b['lang']) : candidate_lang($prospect);
    // Copies carbone : « a@b.be, c@d.be » (ou tableau) → 5 adresses valides max.
    $ccIn = $b['cc'] ?? '';
    $cc = array_values(array_unique(array_filter(
        array_map('trim', is_array($ccIn) ? $ccIn : preg_split('/[,;]+/', (string) $ccIn)),
        fn ($c) => filter_var($c, FILTER_VALIDATE_EMAIL)
    )));
    $cc = array_slice($cc, 0, 5);

    $status = 'brouillon';
    $error  = null;
    $from   = null;

    if ($channel === 'note') {
        $status = $direction === 'entrant' ? 'recu' : 'envoye';        // internal note, just logged
    } elseif ($direction === 'entrant') {
        $status = 'recu';                                              // manually logged incoming e-mail
    } elseif (!smtp_configured()) {
        $status = 'brouillon';                                        // graceful: saved, not sent
    } else {
        $from = setting('smtp_from');
        // E-mail de clôture d'étape : documents du candidat + annexes fixes de
        // l'étape clôturée + annexes de préparation de la prochaine étape.
        // Les trois sources sont commandées par trois cases sur l'étape. La
        // garde est ICI et pas seulement dans le CRM : un onglet périmé, ou un
        // autre appelant, ne doit pas rétablir des pièces qu'on a coupées.
        $posRef = isset($b['stageFileIdx']) && is_numeric($b['stageFileIdx'])
            ? (int) $b['stageFileIdx']
            : (!empty($b['annexesStage']) ? stage_pos_by_name((string) $b['annexesStage']) : null);
        $att = stage_attach_flags($posRef);
        // Les pièces AUTOMATIQUES (documents du candidat, annexes de l'étape,
        // préparation de la suivante), chacune avec sa clé.
        $auto = ($att['docs'] && $prospect !== null && !empty($b['annexesStage']))
            ? stage_document_attachments($prospect, (string) $b['annexesStage'])
            : [];
        if ($att['files'] && isset($b['stageFileIdx']) && is_numeric($b['stageFileIdx'])) {
            $auto = array_merge($auto, stage_annex_files((int) $b['stageFileIdx'], '', $lang));
        }
        if ($att['prep'] && isset($b['nextStageFileIdx']) && is_numeric($b['nextStageFileIdx'])) {
            $auto = array_merge($auto, stage_annex_files((int) $b['nextStageFileIdx'], rtrim(tr_ui('pj.preparation', $lang), ' —'), $lang));
        }
        // Validation des pièces dans l'aperçu (demande client, oct. 2026) :
        // `attachKeys` = les clés que le consultant a laissées cochées ; une
        // pièce automatique absente de la liste ne part pas. Clé `attachKeys`
        // absente du corps = comportement d'avant, tout part.
        if (isset($b['attachKeys']) && is_array($b['attachKeys'])) {
            $garde = array_fill_keys(array_map('strval', $b['attachKeys']), true);
            $auto = array_values(array_filter($auto, fn ($a) => (string) ($a['key'] ?? '') === '' || isset($garde[(string) $a['key']])));
        }
        $annexes = $auto;
        // Envoi ciblé d'UN document généré (panneau d'étape → « Envoyer par e-mail »).
        if (isset($b['attachDocumentId']) && is_numeric($b['attachDocumentId'])) {
            $annexes = array_merge($annexes, single_document_attachment((int) $b['attachDocumentId']));
        }
        // Plusieurs annexes : un rendez-vous s'accompagne souvent d'un dossier
        // ET d'un plan d'accès ; et l'aperçu d'étape permet d'en ajouter. Dix au
        // plus — au-delà, l'e-mail se fait rejeter pour son poids et le
        // candidat ne reçoit rien du tout. Ajoutées à la main : jamais filtrées.
        if (isset($b['attachDocumentIds']) && is_array($b['attachDocumentIds'])) {
            foreach (array_slice($b['attachDocumentIds'], 0, 10) as $docId) {
                if (is_numeric($docId)) $annexes = array_merge($annexes, single_document_attachment((int) $docId));
            }
        }
        // Une même pièce ne part qu'une fois (document déjà joint par l'étape
        // ET ajouté à la main, annexes d'un même modèle…).
        $vus = [];
        $annexes = array_values(array_filter($annexes, function ($a) use (&$vus) {
            $k = (string) ($a['key'] ?? '');
            if ($k === '') return true;
            if (isset($vus[$k])) return false;
            $vus[$k] = true; return true;
        }));
        $sent = smtp_send($to, $subject !== '' ? $subject : '(sans objet)', $body, $error, $annexes, mail_html_for($body, $lang), $cc);
        $status = $sent ? 'envoye' : 'echec';
    }

    // Optional tags (e.g. auto-tag "Étape" for stage e-mails).
    $tags = null;
    if (isset($b['tags']) && is_array($b['tags'])) {
        $clean = [];
        foreach ($b['tags'] as $t) {
            $t = trim(str_replace(',', ' ', (string) $t));
            if ($t !== '' && !in_array($t, $clean, true)) $clean[] = mb_substr($t, 0, 40);
            if (count($clean) >= 12) break;
        }
        $tags = $clean ? implode(',', $clean) : null;
    }

    // Le mot de passe de l'espace candidat part dans l'e-mail mais n'est jamais
    // écrit dans la messagerie : la table serait sinon un annuaire d'accès en
    // clair. Le message envoyé garde le vrai texte, la copie journalisée non.
    $secret = isset($b['secret']) ? (string) $b['secret'] : '';
    $logBody = ($secret !== '' && strpos($body, $secret) !== false)
        ? str_replace($secret, MSG_SECRET_MASK, $body) : $body;

    if (msgs_cc_ready()) {
        db()->prepare('INSERT INTO crm_messages (prospect, direction, channel, to_addr, cc_addr, from_addr, subject, body, status, error, tags, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$prospect, $direction, $channel, $to ?: null, $cc ? mb_substr(implode(', ', $cc), 0, 255) : null, $from, $subject ?: null, $logBody, $status, $error, $tags, $user !== null ? mb_substr($user, 0, 160) : null]);
    } else {
        // migration messagerie-cc.sql pas encore passée : le mail part avec ses
        // copies, seul le journal ne retient pas la liste Cc.
        db()->prepare('INSERT INTO crm_messages (prospect, direction, channel, to_addr, from_addr, subject, body, status, error, tags, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
            ->execute([$prospect, $direction, $channel, $to ?: null, $from, $subject ?: null, $logBody, $status, $error, $tags, $user !== null ? mb_substr($user, 0, 160) : null]);
    }
    return ['ok' => true, 'id' => (int) db()->lastInsertId(), 'status' => $status, 'error' => $error];
}

/** Colonne cc_addr disponible ? (migration messagerie-cc.sql, testée une fois par requête) */
function msgs_cc_ready(): bool
{
    static $ready = null;
    if ($ready === null) {
        try {
            $ready = db()->query("SHOW COLUMNS FROM crm_messages LIKE 'cc_addr'")->fetch() !== false;
        } catch (Throwable $e) {
            $ready = false;
        }
    }
    return $ready;
}

/** Retry sending a message that failed or was left as a draft. */
function msg_resend(int $id): array
{
    $st = db()->prepare('SELECT * FROM crm_messages WHERE id = ?');
    $st->execute([$id]);
    $m = $st->fetch();
    if (!$m) out(['error' => 'not_found'], 404);
    if ($m['channel'] !== 'email' || $m['direction'] !== 'sortant') out(['error' => 'not_sendable'], 422);
    if (!smtp_configured()) out(['error' => 'smtp_not_configured'], 400);
    // Le mot de passe a été masqué à l'enregistrement : le renvoyer tel quel
    // enverrait un message inutilisable. Il faut repartir de la fiche candidat,
    // qui délivrera un nouvel accès.
    if (strpos((string) $m['body'], MSG_SECRET_MASK) !== false) {
        out(['error' => 'contains_secret',
             'message' => "Ce message contient les identifiants de l'espace candidat, qui ne sont pas conservés. Renvoyez l'e-mail depuis la fiche du candidat pour générer un nouvel accès."], 422);
    }
    $err = null;
    $cc = isset($m['cc_addr']) && $m['cc_addr'] !== null ? array_map('trim', explode(',', (string) $m['cc_addr'])) : [];
    $sent = smtp_send((string) $m['to_addr'], (string) ($m['subject'] ?: '(sans objet)'), (string) $m['body'], $err, [], mail_html_for((string) $m['body'], candidate_lang($m['prospect'] ?? null)), $cc);
    db()->prepare('UPDATE crm_messages SET status = ?, error = ?, from_addr = ? WHERE id = ?')
        ->execute([$sent ? 'envoye' : 'echec', $err, setting('smtp_from'), $id]);
    return ['ok' => $sent, 'status' => $sent ? 'envoye' : 'echec', 'error' => $err];
}

/* ---- Réception IMAP (relève des e-mails reçus) ---- */

/** IMAP config — réutilise les identifiants SMTP par défaut (OVH = mêmes). Opt-in. */
function imap_cfg(): ?array
{
    if (setting('imap_enabled') !== '1') return null;
    $user = setting('imap_user') ?: setting('smtp_user');
    $pass = setting('imap_pass') ?: setting('smtp_pass');
    if (!$user || !$pass) return null;
    $host = (string) (setting('imap_host') ?: setting('smtp_host') ?: '');
    $host = (string) preg_replace('#^\w+://#', '', trim($host));      // strip tls://ssl:// prefix
    if ($host === '') return null;
    return ['host' => $host, 'port' => (int) (setting('imap_port') ?: 993), 'user' => (string) $user, 'pass' => (string) $pass];
}

function imap_configured(): bool
{
    return function_exists('imap_open') && imap_cfg() !== null;
}

/** Decode a MIME-encoded header to UTF-8. */
function imap_dec(string $s): string
{
    $out = '';
    foreach (imap_mime_header_decode($s) as $p) {
        $cs = strtolower((string) $p->charset);
        $out .= ($cs && $cs !== 'default' && $cs !== 'utf-8')
            ? (string) @mb_convert_encoding((string) $p->text, 'UTF-8', (string) $p->charset)
            : (string) $p->text;
    }
    return $out;
}

/** Extract a text/plain body (fallback stripped HTML) without marking as read. */
function imap_text_body($imap, int $uid): string
{
    $struct = imap_fetchstructure($imap, $uid, FT_UID);
    $decode = function ($data, $enc) {
        if ($enc === 3) return base64_decode((string) $data);
        if ($enc === 4) return quoted_printable_decode((string) $data);
        return (string) $data;
    };
    if (empty($struct->parts)) {
        return trim(mb_substr($decode(imap_body($imap, $uid, FT_UID | FT_PEEK), $struct->encoding ?? 0), 0, 20000));
    }
    $plain = null; $html = null;
    foreach ($struct->parts as $i => $p) {
        $no = (string) ($i + 1);
        $sub = strtoupper((string) ($p->subtype ?? ''));
        if (($p->type ?? -1) === 0 && $sub === 'PLAIN' && $plain === null) $plain = $no;
        if (($p->type ?? -1) === 0 && $sub === 'HTML' && $html === null) $html = $no;
    }
    $part = $plain ?? $html;
    if ($part === null) return '';
    $pp = $struct->parts[(int) $part - 1] ?? null;
    $txt = $decode(imap_fetchbody($imap, $uid, $part, FT_UID | FT_PEEK), $pp->encoding ?? 0);
    if ($part === $html) $txt = (string) preg_replace('/\s+/', ' ', strip_tags($txt));
    return trim(mb_substr($txt, 0, 20000));
}

/** Fetch recent INBOX e-mails, log new ones as incoming, matched to prospects. */
function imap_fetch(): array
{
    if (!function_exists('imap_open')) out(['error' => 'imap_unavailable'], 400);
    $c = imap_cfg();
    if (!$c) out(['error' => 'imap_not_configured'], 400);

    backfill_incoming_prospects();      // rattache les reçus déjà en base aux candidats liés depuis

    $mbox = sprintf('{%s:%d/imap/ssl/novalidate-cert}INBOX', $c['host'], $c['port']);
    $imap = @imap_open($mbox, $c['user'], $c['pass'], OP_READONLY, 1);
    if (!$imap) out(['error' => 'imap_login_failed', 'detail' => mb_substr((string) imap_last_error(), 0, 200)], 502);

    $byEmail = [];
    foreach (db()->query("SELECT name, email FROM crm_candidates WHERE email IS NOT NULL AND email <> ''") as $r) {
        $byEmail[strtolower(trim((string) $r['email']))] = $r['name'];
    }
    $seen = [];
    foreach (db()->query("SELECT ext_uid FROM crm_messages WHERE ext_uid IS NOT NULL") as $r) $seen[(string) $r['ext_uid']] = true;

    $ids = imap_search($imap, 'SINCE "' . date('d-M-Y', time() - 30 * 86400) . '"', SE_UID) ?: [];
    rsort($ids);
    $ids = array_slice($ids, 0, 40);

    $ins = db()->prepare('INSERT INTO crm_messages (prospect, direction, channel, to_addr, from_addr, subject, body, status, ext_uid, created_at) VALUES (?,?,?,?,?,?,?,?,?,?)');
    $added = 0;
    $bruts = [];
    foreach ($ids as $uid) {
        $key = $c['host'] . ':' . $c['user'] . ':' . $uid;
        if (isset($seen[$key])) continue;
        // NB : imap_fetchheader() n'accepte QUE FT_UID/FT_PREFETCHTEXT/FT_INTERNAL
        // (pas FT_PEEK — ValueError fatale en PHP 8). La boîte est ouverte en
        // OP_READONLY : aucun message n'est marqué comme lu de toute façon.
        $h = imap_rfc822_parse_headers(imap_fetchheader($imap, $uid, FT_UID));
        $fromAddr = !empty($h->from[0]) ? strtolower(($h->from[0]->mailbox ?? '') . '@' . ($h->from[0]->host ?? '')) : '';
        $subject = isset($h->subject) ? imap_dec((string) $h->subject) : '';
        $when = isset($h->date) ? date('Y-m-d H:i:s', strtotime((string) $h->date) ?: time()) : date('Y-m-d H:i:s');
        $body = imap_text_body($imap, (int) $uid);
        $ins->execute([$byEmail[$fromAddr] ?? null, 'entrant', 'email', null, $fromAddr ?: null, mb_substr($subject, 0, 255), $body, 'recu', $key, $when]);
        $added++;
        // Un rebond (« Undelivered », « Non remis »…) : son texte BRUT, partie
        // « delivery-status » comprise, sert à retrouver l'adresse refusée.
        if (preg_match('/^(mailer-daemon|postmaster)@/i', $fromAddr) || preg_match('/undeliver|delivery status notification|non remis|non distribu|mail delivery failed|returned mail|failure notice|unzustellbar|onbestelbaar/i', $subject)) {
            $bruts[(int) db()->lastInsertId()] = mb_substr((string) @imap_body($imap, (int) $uid, FT_UID | FT_PEEK), 0, 400000);
        }
    }
    imap_close($imap);
    // Les rebonds relevés ici rejoignent la fiche de l'adresse refusée.
    rebonds_rattacher($bruts);
    if ($added > 0) { try { webpush_broadcast(); } catch (Throwable $e) { /* push best-effort */ } }
    return ['ok' => true, 'fetched' => count($ids), 'added' => $added];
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
        // Même règle qu'à chaque requête : sans administrateur actif, ce compte le devient.
        $u = crm_admin_si_aucun($u);
        audit_log('login', 'user', $email, ['role' => $u['role']], ['id' => (int) $u['id'], 'name' => $u['name'], 'email' => $u['email']]);
        out(['ok' => true, 'user' => ['name' => $u['name'], 'email' => $u['email'], 'role' => $u['role']]]);
    }
    if ($method === 'POST' && $path === '/logout') {
        if (!empty($_SESSION['crm_user_id'])) {
            $st = db()->prepare('SELECT email FROM crm_users WHERE id = ?');
            $st->execute([(int) $_SESSION['crm_user_id']]);
            crm_log((int) $_SESSION['crm_user_id'], (string) ($st->fetchColumn() ?: ''), 'logout');
            audit_log('logout', 'user', '');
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
    /* --- Mot de passe oublié : étape 1, demande d'un code ---------------- *
     * Réponse toujours identique : la route ne doit pas révéler quels e-mails
     * correspondent à un compte consultant. */
    if ($method === 'POST' && $path === '/password/forgot') {
        ensure_password_reset_schema();
        $body = json_decode(file_get_contents('php://input') ?: 'null', true);
        $email = is_array($body) ? strtolower(trim((string) ($body['email'] ?? ''))) : '';
        $done = ['ok' => true, 'message' => "Si un compte consultant existe pour cette adresse, un code vient de lui être envoyé."];
        usleep(300000);                                   // même temps de réponse dans tous les cas
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) out($done);
        $u = crm_find_user($email);
        if (!$u || (int) $u['active'] !== 1) out($done);
        $uid = (int) $u['id'];
        try {
            // Pas plus de 3 demandes par heure et par compte : sinon la boîte du
            // consultant devient une cible de harcèlement.
            $st = db()->prepare('SELECT COUNT(*) FROM crm_password_resets WHERE user_id = ? AND created_at > (NOW() - INTERVAL 1 HOUR)');
            $st->execute([$uid]);
            if ((int) $st->fetchColumn() >= 3) out($done);
            // Une nouvelle demande annule les codes encore valides.
            db()->prepare('UPDATE crm_password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute([$uid]);
            $code = crm_reset_code();
            db()->prepare('INSERT INTO crm_password_resets (user_id, code_hash, expires_at, request_ip) VALUES (?,?,(NOW() + INTERVAL 30 MINUTE),?)')
                ->execute([$uid, crm_reset_hash($code), $_SERVER['REMOTE_ADDR'] ?? null]);
        } catch (Throwable $e) { out($done); }
        if (smtp_configured()) {
            $subject = 'Votre code de réinitialisation — CRM L\'Atelier By';
            $mail = "Bonjour " . ($u['name'] ?: '') . ",\n\n"
                . "Une réinitialisation du mot de passe de votre compte consultant a été demandée.\n\n"
                . "Votre code : " . $code . "\n\n"
                . "Saisissez-le sur l'écran de connexion du CRM avec votre nouveau mot de passe.\n"
                . "Ce code est valable 30 minutes et ne fonctionne qu'une fois.\n\n"
                . "Si vous n'êtes pas à l'origine de cette demande, ignorez ce message : votre mot de passe actuel reste valable.";
            $err = null;
            smtp_send((string) $u['email'], $subject, $mail, $err, [], mail_html_for($mail));
        }
        crm_log($uid, $email, 'reset_requested');
        out($done);
    }

    /* --- Mot de passe oublié : étape 2, code + nouveau mot de passe ------- */
    if ($method === 'POST' && $path === '/password/reset') {
        ensure_password_reset_schema();
        $body = json_decode(file_get_contents('php://input') ?: 'null', true);
        $email = is_array($body) ? strtolower(trim((string) ($body['email'] ?? ''))) : '';
        $code  = is_array($body) ? strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) ($body['code'] ?? ''))) : '';
        $pw    = is_array($body) ? (string) ($body['password'] ?? '') : '';
        if (strlen($pw) < 10) out(['error' => 'weak_password'], 422);
        usleep(300000);
        $u = $email !== '' ? crm_find_user($email) : null;
        // Message unique : un code refusé ne doit pas dire si l'adresse existe.
        $reject = function () use ($email) {
            crm_log(null, $email, 'reset_failure');
            out(['error' => 'bad_code'], 400);
        };
        if (!$u || (int) $u['active'] !== 1 || $code === '') $reject();
        $uid = (int) $u['id'];
        $st = db()->prepare('SELECT id, attempts, code_hash FROM crm_password_resets WHERE user_id = ? AND used_at IS NULL AND expires_at > NOW() ORDER BY id DESC LIMIT 1');
        $st->execute([$uid]);
        $row = $st->fetch();
        if (!$row) $reject();
        // 5 essais par code, puis il est brûlé. Avec 3 codes par heure au plus,
        // cela borne les tentatives à 15/heure contre 32^8 combinaisons.
        if ((int) $row['attempts'] >= 5) {
            db()->prepare('UPDATE crm_password_resets SET used_at = NOW() WHERE id = ?')->execute([(int) $row['id']]);
            $reject();
        }
        if (!hash_equals((string) $row['code_hash'], crm_reset_hash($code))) {
            db()->prepare('UPDATE crm_password_resets SET attempts = attempts + 1 WHERE id = ?')->execute([(int) $row['id']]);
            $reject();
        }
        db()->prepare('UPDATE crm_users SET password_hash = ?, last_login_at = NOW() WHERE id = ?')
            ->execute([password_hash($pw, PASSWORD_BCRYPT), $uid]);
        db()->prepare('UPDATE crm_password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL')->execute([$uid]);
        crm_log($uid, $email, 'reset');
        session_regenerate_id(true);
        $_SESSION['crm_auth'] = true;
        $_SESSION['crm_user_id'] = $uid;
        crm_log($uid, $email, 'success');
        audit_log('password_reset', 'user', $email, [], ['id' => $uid, 'name' => $u['name'], 'email' => $u['email']]);
        out(['ok' => true, 'user' => ['name' => $u['name'], 'email' => $u['email'], 'role' => $u['role']]]);
    }

    // Relève IMAP déclenchable par cron (token) → push même app fermée.
    // Ex. cron OVH toutes les 5 min : curl -s "https://.../api/cron/fetch?token=XXX"
    if ($method === 'GET' && $path === '/cron/fetch') {
        if (($_GET['token'] ?? '') === '' || ($_GET['token'] ?? '') !== setting('cron_token')) out(['error' => 'forbidden'], 403);
        // Témoin de passage, affiché dans Paramètres → Intégrations : un cron
        // arrêté ne se voit nulle part ailleurs. Heure de Bruxelles, comme les
        // rappels : l'écran la compare à l'horloge du navigateur, et un PHP
        // réglé en UTC la vieillissait de deux heures l'été — « cron arrêté »
        // en permanence alors qu'il tournait.
        $cronNow = (new DateTime('now', new DateTimeZone('Europe/Brussels')))->format('Y-m-d H:i:s');
        try { setting_put('cron_last_run', $cronNow); } catch (Throwable $e) { /* jamais bloquant */ }
        // Plus de rappel automatique de rendez-vous (décision client). Il
        // partait 24 h avant, avec un texte écrit en dur que personne ne
        // pouvait relire ni modifier — le même reproche que les relances.
        $reminders = 0;
        // Relances & archivage automatiques (au plus 1×/jour, jamais bloquant).
        $followup = null;
        try { $followup = followup_run(false); } catch (Throwable $e) { /* jamais bloquant */ }
        // Fiches d'immersion non rendues : J+1 à l'accompagnant, J+3 au
        // responsable. Relances INTERNES uniquement, jamais au candidat.
        $immersion = null;
        try { $immersion = immersion_relances(); } catch (Throwable $e) { /* jamais bloquant */ }
        // Leads sans réponse : une relance à J+7, clôture à J+14.
        $leads = null;
        try { $leads = lead_silence_run(false); } catch (Throwable $e) { /* jamais bloquant */ }
        // Formulaires Facebook : rattrapage des leads dont le webhook se serait
        // perdu — au plus une fois par heure, sur les trois derniers jours.
        // Pas avant que l'historique soit réglé (meta_cron_ouvert) : il le
        // prendrait pour des leads en direct.
        try {
            $der = strtotime((string) setting('meta_cron_last')) ?: 0;
            if (meta_configured() && time() - $der >= 3600 && meta_cron_ouvert() !== null) {
                setting_put('meta_cron_last', date('Y-m-d H:i:s'));
                try { $mr = meta_rattrapage(3, false); } catch (Throwable $e) { $mr = ['ok' => false, 'error' => $e->getMessage()]; }
                // Le bilan est gardé : jeté, un rattrapage qui échoue toutes
                // les heures ne se voyait nulle part.
                setting_put('meta_cron_result', json_encode([
                    'at' => $cronNow, 'ok' => !empty($mr['ok']),
                    'error' => isset($mr['error']) && $mr['error'] !== null && $mr['error'] !== '' ? (string) $mr['error'] : null,
                    'crees' => (int) ($mr['crees'] ?? 0), 'erreurs' => (int) ($mr['erreurs'] ?? 0),
                ], JSON_UNESCAPED_UNICODE));
            }
        } catch (Throwable $e) { /* jamais bloquant */ }
        // Sonde Meta : au plus un passage par heure (meta_sonde.at) ; e-mail à
        // l'équipe seulement quand l'état change.
        try {
            $sd = json_decode((string) setting('meta_sonde'), true);
            $der = is_array($sd) ? (strtotime((string) ($sd['at'] ?? '')) ?: 0) : 0;
            if (trim((string) setting('meta_app_id')) !== '' && time() - $der >= 3600) meta_sonde_passer();
        } catch (Throwable $e) { error_log('meta sonde : ' . $e->getMessage()); }
        // Leads à relire (sans e-mail lus par une lecture plus ancienne,
        // réponses jamais gardées) : un passage SILENCIEUX par heure — une
        // adresse retrouvée devient une fiche sans attendre qu'on clique.
        try {
            $der = strtotime((string) setting('meta_relire_last')) ?: 0;
            if (meta_configured() && time() - $der >= 3600 && meta_a_relire() > 0) {
                setting_put('meta_relire_last', date('Y-m-d H:i:s'));
                meta_appel_franchise('/meta/relire', ['silencieux' => true]);
            }
        } catch (Throwable $e) { /* jamais bloquant */ }
        // Leads en attente d'un formulaire validé depuis (écran Leads fermé
        // avant la fin, validation d'un autre poste) : repris ici.
        try {
            if (meta_attente_validee() > 0) meta_traiter_attente();
        } catch (Throwable $e) { /* jamais bloquant */ }
        if (!imap_configured()) out(['ok' => true, 'reminders' => $reminders, 'followup' => $followup, 'immersion' => $immersion, 'leads' => $leads, 'imap' => 'not_configured']);
        $r = imap_fetch();
        if (is_array($r)) { $r['reminders'] = $reminders; $r['followup'] = $followup; $r['immersion'] = $immersion; $r['leads'] = $leads; }
        out($r);
    }

    /* =====================================================================
     * Questionnaire public — page à part, sans compte ni mot de passe.
     *
     * Le jeton est NOMINATIF : un formulaire, un candidat. Il n'ouvre que ce
     * questionnaire, jamais l'espace candidat — contrairement à l'ancien lien
     * d'étape, qui transportait le vrai mot de passe dans l'URL.
     *
     * Ces deux routes vivent AVANT le contrôle d'authentification : c'est le
     * jeton, et lui seul, qui autorise.
     * ================================================================== */
    /* ---- Évaluation d'immersion par jeton : l'accompagnant est souvent un
           franchisé sans compte CRM. Comme les deux routes ci-dessous, celles-ci
           vivent AVANT le contrôle d'authentification — c'est le jeton, et lui
           seul, qui autorise, et il n'ouvre QUE cette évaluation-là. ---- */
    if (($method === 'GET' || $method === 'POST') && $path === '/public/immersion') {
        ensure_immersion_schema();
        $bad = ['error' => 'bad_token', 'message' => "Ce lien n'est plus valable. Demandez-en un nouveau au responsable recrutement."];
        $body = $method === 'POST' ? json_decode(file_get_contents('php://input') ?: 'null', true) : null;
        if ($method === 'POST' && !is_array($body)) out(['error' => 'bad_body'], 422);
        $t = trim((string) ($method === 'POST' ? ($body['t'] ?? '') : ($_GET['t'] ?? '')));
        if ($t === '') out($bad, 400);
        $st = db()->prepare('SELECT * FROM crm_immersion_evals WHERE token_hash = ? AND expires_at > NOW() LIMIT 1');
        $st->execute([immersion_token_hash($t)]);
        $ev = $st->fetch();
        if (!$ev) out($bad, 400);
        $ds = db()->prepare('SELECT * FROM crm_immersion_days WHERE id = ? LIMIT 1');
        $ds->execute([(int) $ev['day_id']]);
        $day = $ds->fetch();
        if (!$day) out($bad, 400);

        if ($method === 'GET') {
            out([
                'ok' => true,
                'candidate' => (string) $day['candidate'],
                'date' => (string) $day['day_date'],
                'spot' => (string) $day['spot_label'],
                'hostName' => (string) $ev['host_name'],
                'hostRole' => (string) $ev['host_role'],
                'done' => $ev['submitted_at'] !== null,
                'eval' => $ev['submitted_at'] !== null ? immersion_eval_public($ev) : null,
            ]);
        }

        // Une évaluation ne se rend qu'une fois : sans cela, un lien qui
        // traîne dans une boîte mail permettrait de réécrire une décision
        // déjà transmise au responsable recrutement.
        if ($ev['submitted_at'] !== null) out(['error' => 'deja_rendu', 'message' => 'Cette évaluation a déjà été enregistrée.'], 409);

        $notes = [];
        foreach (['q1', 'q2', 'q3', 'q4', 'q5'] as $k) {
            $v = (int) ($body[$k] ?? 0);
            if ($v < 1 || $v > 10) out(['error' => 'note_manquante', 'message' => 'Les cinq questions doivent être notées de 1 à 10.'], 422);
            $notes[$k] = $v;
        }
        $decision = strtoupper(trim((string) ($body['decision'] ?? '')));
        if ($decision !== 'GO' && $decision !== 'NOGO') out(['error' => 'decision_manquante', 'message' => 'La décision GO ou NO GO est obligatoire.'], 422);
        // Trois lignes minimum, y compris pour un NO GO : le motif reste
        // consultable dans l'historique du candidat, il doit donc exister.
        $just = trim((string) ($body['justification'] ?? ''));
        if (mb_strlen($just) < 60) out(['error' => 'justification_courte', 'message' => 'La justification est obligatoire — trois lignes au minimum.'], 422);
        $heure = static fn ($v) => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', trim((string) $v)) ? trim((string) $v) : '';
        $arr = $heure($body['arrivee'] ?? '');
        $dep = $heure($body['depart'] ?? '');
        if ($arr === '' || $dep === '') out(['error' => 'heures_manquantes', 'message' => "Les heures d'arrivée et de départ réelles sont obligatoires."], 422);

        // Le score est RECALCULÉ ici et jamais lu depuis le navigateur : c'est
        // la seule façon qu'il corresponde toujours aux cinq notes affichées.
        $score = array_sum($notes);
        db()->prepare('UPDATE crm_immersion_evals
                          SET arrivee = ?, depart = ?, q1 = ?, q2 = ?, q3 = ?, q4 = ?, q5 = ?, score = ?,
                              decision = ?, justification = ?, verbatim = ?, a_creuser = ?, submitted_at = NOW()
                        WHERE id = ?')
            ->execute([
                $arr, $dep, $notes['q1'], $notes['q2'], $notes['q3'], $notes['q4'], $notes['q5'], $score,
                $decision, $just,
                mb_substr(trim((string) ($body['verbatim'] ?? '')), 0, 2000),
                mb_substr(trim((string) ($body['aCreuser'] ?? '')), 0, 2000),
                (int) $ev['id'],
            ]);
        immersion_apres_evaluation((int) $day['id']);
        out(['ok' => true, 'score' => $score, 'lecture' => immersion_lecture($score)]);
    }

    if ($method === 'GET' && $path === '/public/form') {
        ensure_forms_schema();
        $t = trim((string) ($_GET['t'] ?? ''));
        $bad = ['error' => 'bad_token', 'message' => "Ce lien n'est plus valable. Demandez-en un nouveau à votre interlocuteur."];
        if ($t === '') out($bad, 400);
        $st = db()->prepare('SELECT * FROM crm_form_tokens WHERE token_hash = ? AND expires_at > NOW() LIMIT 1');
        $st->execute([form_token_hash($t)]);
        $tok = $st->fetch();
        if (!$tok) out($bad, 400);
        $def = null;
        foreach (forms_all(true) as $f) if ((int) $f['id'] === (int) $tok['form_id']) { $def = $f; break; }
        if (!$def) out($bad, 400);
        // Les points ne sortent JAMAIS vers le candidat : il n'a pas à savoir
        // quelle réponse « rapporte » le plus.
        $fields = array_map(static function (array $f): array {
            unset($f['points']);
            return $f;
        }, $def['fields']);
        $first = trim(explode(' ', trim((string) $tok['candidate']))[0] ?? '');
        // Lien ouvert : preuve que l'e-mail qui le porte est arrivé (colonne 1er e-mail du Parcours).
        try { db()->prepare('UPDATE crm_form_tokens SET opened_at = NOW() WHERE id = ? AND opened_at IS NULL')->execute([(int) $tok['id']]); }
        catch (Throwable $e) { /* colonne absente : sans gravité */ }
        out([
            'ok' => true, 'name' => $def['name'], 'intro' => $def['intro'], 'fields' => $fields,
            'firstName' => $first, 'done' => $tok['used_at'] !== null,
        ]);
    }

    if ($method === 'POST' && $path === '/public/form') {
        ensure_forms_schema();
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $t = trim((string) ($b['t'] ?? ''));
        $bad = ['error' => 'bad_token', 'message' => "Ce lien n'est plus valable."];
        if ($t === '') out($bad, 400);
        $st = db()->prepare('SELECT * FROM crm_form_tokens WHERE token_hash = ? AND expires_at > NOW() LIMIT 1');
        $st->execute([form_token_hash($t)]);
        $tok = $st->fetch();
        if (!$tok) out($bad, 400);
        $fid = (int) $tok['form_id'];
        $email = strtolower(trim((string) $tok['email']));
        $def = null;
        foreach (forms_all(true) as $f) if ((int) $f['id'] === $fid) { $def = $f; break; }
        if (!$def) out($bad, 400);

        $in = (isset($b['answers']) && is_array($b['answers'])) ? $b['answers'] : [];
        $values = [];
        foreach ($def['fields'] as $f) {
            if (form_est_section($f)) continue;             // un titre n'attend pas de réponse
            $raw = $in[(string) $f['id']] ?? null;
            $list = is_array($raw) ? array_map(fn ($x) => trim((string) $x), $raw) : [trim((string) ($raw ?? ''))];
            $list = array_values(array_filter($list, fn ($x) => $x !== ''));
            $v = implode(' · ', $list);
            if (($f['ftype'] ?? '') === 'dispo') $v = form_dispo_normaliser($v, $f['options'] ?? []);
            // Photo : rangée sur la fiche, la réponse dit « Photo jointe ».
            if (($f['ftype'] ?? '') === 'photo') $v = form_photo_reponse(db(), $v, $email, 'questionnaire', (string) $tok['candidate']);
            // Champs obligatoires : imposés côté serveur, pas seulement à
            // l'écran — un navigateur peut toujours contourner le formulaire.
            if (!empty($f['required']) && $v === '') {
                out(['error' => 'incomplete', 'field' => (int) $f['id'],
                     'message' => 'La question « ' . $f['label'] . ' » est obligatoire.'], 422);
            }
            $values[(int) $f['id']] = mb_substr($v, 0, 4000);
        }

        $pdo = db();
        $pdo->beginTransaction();
        try {
            $ins = $pdo->prepare(
                'INSERT INTO crm_form_answers (form_id, field_id, email, value, submitted_at) VALUES (?,?,?,?,NOW())
                 ON DUPLICATE KEY UPDATE value = VALUES(value), submitted_at = VALUES(submitted_at)'
            );
            foreach ($values as $fieldId => $v) $ins->execute([$fid, $fieldId, $email, $v]);
            $pdo->prepare('UPDATE crm_form_tokens SET used_at = NOW() WHERE id = ?')->execute([(int) $tok['id']]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            error_log('public form: ' . $e->getMessage());
            out(['error' => 'save_failed'], 500);
        }

        // Score → palier : même calcul que la saisie par téléphone (une seule
        // implémentation, sinon le classement dépendrait du canal).
        $r = form_score_apply($def, $values, $email, (string) $tok['candidate'], 'Questionnaire public');
        out(['ok' => true, 'score' => $r['score'], 'tier' => $r['tier'], 'applied' => $r['applied']]);
    }

    /* --- Réponse SMS (SMSAPI, Callback « 2Way SMS ») ---
     * Publique (SMSAPI n'a pas de session), protégée par la clé de l'adresse.
     * SMSAPI exige la réponse « OK » en texte : un simple 200 ne suffit pas.
     * Champs : sms_from, sms_to, sms_text, sms_date (+ MsgId) ; GET accepté
     * pour le bouton de test du panneau. */
    /* Accusé de réception d'un SMS envoyé (client, oct. 2026 : « comment être
     * sûr que le SMS est arrivé ? ») : SMSAPI rappelle l'adresse posée sur
     * chaque SMS (notify_url, sms_suivi_url) avec MsgId, status, status_name,
     * donedate — plusieurs statuts d'un coup, séparés par des virgules.
     * PUBLIQUE, protégée par la clé des réponses SMS ; répond « OK » (SMSAPI
     * l'exige). Le statut se range sur la ligne du fil ; les onglets ouverts
     * relisent (state_seen) : un SMS non délivré entre dans « À traiter ». */
    if (($method === 'POST' || $method === 'GET') && $path === '/sms/statut') {
        $cle = trim((string) setting('sms_reponse_cle'));
        if ($cle === '' || !hash_equals($cle, (string) ($_GET['k'] ?? ''))) { http_response_code(403); header('Content-Type: text/plain'); echo 'forbidden'; exit; }
        $src = $method === 'POST' ? ($_POST ?: (json_decode(file_get_contents('php://input') ?: 'null', true) ?: [])) + $_GET : $_GET;
        $r = sms_suivi_recevoir(db(), is_array($src) ? $src : []);
        if ($r['n'] > 0) {
            setting_put('sms_statut_dernier', date('Y-m-d H:i:s'));
            db()->exec("INSERT INTO crm_settings (skey, svalue) VALUES ('state_seen', '1') ON DUPLICATE KEY UPDATE svalue = CAST(svalue AS UNSIGNED) + 1");
        }
        header('Content-Type: text/plain');
        echo 'OK';
        exit;
    }
    if (($method === 'POST' || $method === 'GET') && $path === '/sms/recu') {
        $cle = trim((string) setting('sms_reponse_cle'));
        if ($cle === '' || !hash_equals($cle, (string) ($_GET['k'] ?? ''))) { http_response_code(403); header('Content-Type: text/plain'); echo 'forbidden'; exit; }
        $src = $method === 'POST' ? ($_POST ?: (json_decode(file_get_contents('php://input') ?: 'null', true) ?: [])) : $_GET;
        $de = (string) ($src['sms_from'] ?? $src['from'] ?? '');
        $texte = trim((string) ($src['sms_text'] ?? $src['message'] ?? $src['text'] ?? ''));
        if (preg_replace('/\D/', '', $de) !== '' && $texte !== '') {
            try { sms_recu_enregistrer($de, $texte, (string) ($src['sms_to'] ?? $src['to'] ?? ''), (string) ($src['sms_date'] ?? ''), (string) ($src['MsgId'] ?? $src['msg_id'] ?? '')); }
            catch (Throwable $e) { error_log('sms recu : ' . $e->getMessage()); }
        }
        header('Content-Type: text/plain; charset=utf-8');
        echo 'OK';
        exit;
    }

    /* --- Newsletters : désinscription (lien du pied de chaque lettre) et
     * images (balises <img> lues par les messageries). Publiques : ni l'une ni
     * l'autre n'a de session. La désinscription est signée (HMAC de l'adresse). */
    if ($method === 'GET' && $path === '/nl/stop') {
        nl_schema();
        $e = strtolower(trim((string) ($_GET['e'] ?? '')));
        $ok = $e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL) && hash_equals(nl_jeton_stop($e), (string) ($_GET['t'] ?? ''));
        if ($ok) {
            try {
                $st = db()->prepare('SELECT id, name FROM crm_candidates WHERE LOWER(TRIM(email)) = ? AND nl_stop IS NULL');
                $st->execute([$e]);
                $fiches = $st->fetchAll();
                if ($fiches) {
                    db()->prepare('UPDATE crm_candidates SET nl_stop = NOW() WHERE LOWER(TRIM(email)) = ? AND nl_stop IS NULL')->execute([$e]);
                    foreach ($fiches as $f) {
                        db()->prepare('INSERT INTO crm_messages (prospect, direction, channel, subject, body, status, tags, created_by) VALUES (?,?,?,?,?,?,?,?)')
                            ->execute([(string) $f['name'], 'sortant', 'note', 'Désinscrit des newsletters', 'Le candidat a cliqué « Se désinscrire » au pied d’une newsletter. Les messages de son dossier continuent.', 'envoye', 'Newsletter', 'Candidat']);
                    }
                    db()->exec("INSERT INTO crm_settings (skey, svalue) VALUES ('state_seen', '1') ON DUPLICATE KEY UPDATE svalue = CAST(svalue AS UNSIGNED) + 1");
                }
            } catch (Throwable $ex) { error_log('nl stop : ' . $ex->getMessage()); }
        }
        nl_page_stop((string) ($_GET['l'] ?? 'fr'), $ok);
    }
    /* « 🙋 Je suis intéressé(e) » d'une newsletter : GET = page de
     * confirmation (un antivirus de messagerie qui ouvre le lien ne réactive
     * personne), POST = la réactivation (nl_interet_appliquer). Signé. */
    if (($method === 'GET' || $method === 'POST') && $path === '/nl/interet') {
        nl_schema();
        $src = $method === 'POST' ? $_POST + $_GET : $_GET;
        $lang = (string) ($src['l'] ?? 'fr');
        $x = nl_interet_lire(db(), (string) ($src['e'] ?? ''), (int) ($src['ed'] ?? 0), (string) ($src['b'] ?? ''), (string) ($src['t'] ?? ''));
        if (!$x) nl_page_interet('ko', $lang);
        if ($method === 'GET' && !empty($src['non'])) nl_page_interet('annule', $lang, $x);
        if ($method === 'GET') nl_page_interet($x['deja'] !== '' ? 'merci' : 'confirmer', $lang, $x);
        try { nl_interet_appliquer(db(), $x); }
        catch (Throwable $e) { error_log('nl interet : ' . $e->getMessage()); nl_page_interet('ko', $lang); }
        nl_page_interet('merci', $lang, $x);
    }
    if ($method === 'GET' && preg_match('#^/nl/doc/([a-f0-9]{24})$#', $path, $m)) {
        nl_schema();
        $st = db()->prepare('SELECT nom, mime, data FROM crm_nl_docs WHERE cle = ?');
        $st->execute([$m[1]]);
        $doc = $st->fetch();
        if (!$doc) { http_response_code(404); header('Content-Type: text/plain'); echo 'not found'; exit; }
        $nomFichier = preg_replace('/[^A-Za-z0-9._ -]/', '_', (string) $doc['nom']) ?: 'document.pdf';
        header('Content-Type: ' . $doc['mime']);
        header('Content-Disposition: inline; filename="' . $nomFichier . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: public, max-age=86400');
        header('Content-Length: ' . strlen((string) $doc['data']));
        echo $doc['data'];
        exit;
    }
    if ($method === 'GET' && preg_match('#^/nl/img/([a-f0-9]{24})$#', $path, $m)) {
        nl_schema();
        $st = db()->prepare('SELECT mime, data FROM crm_nl_images WHERE cle = ?');
        $st->execute([$m[1]]);
        $img = $st->fetch();
        if (!$img) { http_response_code(404); header('Content-Type: text/plain'); echo 'not found'; exit; }
        header('Content-Type: ' . $img['mime']);
        header('Cache-Control: public, max-age=31536000, immutable');
        header('Content-Length: ' . strlen((string) $img['data']));
        echo $img['data'];
        exit;
    }

    /* --- everything below requires an authenticated consultant --- */
    require_crm_auth();

    /* --- Lien nominatif vers la page publique d'un questionnaire. --- */
    if ($method === 'POST' && preg_match('#^/forms/(\d+)/link$#', $path, $m)) {
        ensure_forms_schema();
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $fid = (int) $m[1];
        $email = strtolower(trim((string) ($b['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) out(['error' => 'email_invalid'], 422);
        $name = mb_substr(trim((string) ($b['candidate'] ?? '')), 0, 190);
        if ($name === '') {
            try {
                $q = db()->prepare('SELECT name FROM crm_candidates WHERE email = ? ORDER BY id DESC LIMIT 1');
                $q->execute([$email]);
                $name = (string) ($q->fetchColumn() ?: '');
            } catch (Throwable $e) { /* fiche absente : lien sans nom */ }
        }
        $ok = false;
        foreach (forms_all(true) as $f) if ((int) $f['id'] === $fid) { $ok = true; break; }
        if (!$ok) out(['error' => 'not_found'], 404);
        $days = max(1, min(120, (int) ($b['days'] ?? 30)));
        $tok = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $u = crm_current_user();
        try {
            db()->prepare('INSERT INTO crm_form_tokens (form_id, email, candidate, token_hash, expires_at, created_by)
                           VALUES (?,?,?,?,(NOW() + INTERVAL ? DAY),?)')
                ->execute([$fid, $email, $name, form_token_hash($tok), $days, mb_substr((string) ($u['name'] ?? ''), 0, 160)]);
        } catch (Throwable $e) {
            error_log('form link: ' . $e->getMessage());
            out(['error' => 'link_failed'], 500);
        }
        audit_log('form_link_issued', 'candidate', $email, ['form' => $fid, 'days' => $days]);
        out(['ok' => true, 'link' => rtrim(crm_portal_url(), '/') . '/#q=' . $tok, 'days' => $days]);
    }

    /* --- Relances & inactivité --- */
    // Simulation : ce que le moteur ferait aujourd'hui, groupé par étape, sans rien exécuter.
    if ($method === 'GET' && $path === '/followup/next') {
        // « ⏰ J-x » du pipeline : la prochaine échéance de relance par candidat.
        out(['next' => followup_next()]);
    }
    if ($method === 'GET' && $path === '/followup/dry-run') {
        out(followup_run(true));
    }
    // Passage manuel immédiat (recette / rattrapage) — ignore l'heure et le « déjà passé aujourd'hui ».
    if ($method === 'POST' && $path === '/followup/run') {
        out(followup_run(false, true));
    }
    // Journal : tout, ou celui d'un candidat (badges de la fiche).
    if ($method === 'GET' && $path === '/followup/logs') {
        ensure_followup_schema();
        $rows = [];
        try {
            if (!empty($_GET['prospect'])) {
                $st = db()->prepare('SELECT * FROM crm_followup_logs WHERE candidate = ? ORDER BY created_at DESC, id DESC LIMIT 200');
                $st->execute([(string) $_GET['prospect']]);
                $rows = $st->fetchAll();
            } else {
                $rows = db()->query('SELECT * FROM crm_followup_logs ORDER BY created_at DESC, id DESC LIMIT 500')->fetchAll();
            }
        } catch (Throwable $e) {}
        out(['logs' => array_map(fn ($r) => [
            'candidate' => $r['candidate'], 'stageIdx' => (int) $r['stage_idx'], 'stageLabel' => $r['stage_label'],
            'event' => $r['event'], 'reminderNo' => (int) $r['reminder_no'], 'trigger' => $r['trigger_by'],
            'payload' => $r['payload'] ? (json_decode((string) $r['payload'], true) ?: null) : null, 'createdAt' => $r['created_at'],
        ], $rows)]);
    }
    // Statistiques par étape : relances envoyées, réponses après relance, archivages auto.
    if ($method === 'GET' && $path === '/followup/stats') {
        ensure_followup_schema();
        $stats = [];
        try {
            foreach (db()->query("SELECT stage_idx, stage_label, SUM(event='relance') AS reminders, SUM(event='archivage') AS archived, COUNT(DISTINCT candidate) AS candidates FROM crm_followup_logs WHERE event IN ('relance','archivage') GROUP BY stage_idx, stage_label ORDER BY stage_idx") as $r) {
                $replied = 0;
                try {
                    $st = db()->prepare("SELECT COUNT(DISTINCT l.candidate) FROM crm_followup_logs l WHERE l.stage_idx = ? AND l.event='relance' AND EXISTS (SELECT 1 FROM crm_messages m WHERE m.prospect = l.candidate AND m.direction='entrant' AND m.created_at > l.created_at)");
                    $st->execute([(int) $r['stage_idx']]);
                    $replied = (int) $st->fetchColumn();
                } catch (Throwable $e) {}
                $stats[] = ['stageIdx' => (int) $r['stage_idx'], 'stageLabel' => (string) $r['stage_label'],
                    'reminders' => (int) $r['reminders'], 'archived' => (int) $r['archived'],
                    'candidates' => (int) $r['candidates'], 'replied' => $replied];
            }
        } catch (Throwable $e) {}
        out(['stats' => $stats]);
    }
    // Réactivation (unitaire ou en masse) : retour à l'étape de sortie, compteurs
    // remis à zéro (nouvelle entrée d'étape + activité = maintenant), traçée.
    if ($method === 'POST' && $path === '/followup/reactivate') {
        ensure_followup_schema();
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        $names = array_values(array_filter(array_map('strval', (array) ($b['names'] ?? []))));
        if (!$names) out(['error' => 'names_required'], 422);
        $done = 0;
        foreach ($names as $name) {
            try {
                $st = db()->prepare('SELECT * FROM crm_candidates WHERE name = ? AND closed = 1 LIMIT 1');
                $st->execute([$name]);
                $c = $st->fetch();
                if (!$c) continue;
                $backTo = isset($c['closed_stage_idx']) && $c['closed_stage_idx'] !== null ? (int) $c['closed_stage_idx'] : (int) $c['stage_idx'];
                db()->prepare("UPDATE crm_candidates SET closed = 0, auto_archived = 0, closure_reason = NULL, closure_note = '', closed_date = '', closed_by = '', stage_idx = ?, stage_changed_at = NOW(), last_activity_at = NOW() WHERE id = ?")
                    ->execute([$backTo, (int) $c['id']]);
                $lblSt = db()->prepare('SELECT name FROM crm_stages WHERE position = ? LIMIT 1');
                $lblSt->execute([$backTo]);
                db()->prepare("INSERT INTO crm_followup_logs (candidate, stage_idx, stage_label, event, reminder_no, trigger_by, entered_at, payload) VALUES (?,?,?,?,0,'manuel',NOW(),NULL)")
                    ->execute([$name, $backTo, (string) ($lblSt->fetchColumn() ?: ''), 'reactivation']);
                audit_log('candidate_reactivated', 'candidate', $name, ['stage_idx' => $backTo]);
                $done++;
            } catch (Throwable $e) { /* candidat suivant */ }
        }
        if ($done) crm_bump_state_rev();
        out(['ok' => true, 'reactivated' => $done]);
    }

    /* --- Chatbox (crm_chat_messages) : fil consultant ↔ candidat.
     *     Le candidat écrit depuis la bulle de l'espace candidat ; tout arrive
     *     ici, dans le panneau « Chat avec le candidat » de la fiche. La clé
     *     du fil est l'e-mail du candidat (le même qui ouvre son portail). --- */
    if ($method === 'GET' && $path === '/chat-unread') {
        ensure_crm_chat_schema();
        $rows = db()->query("SELECT chat_email, COUNT(*) AS n FROM crm_chat_messages WHERE sender = 'candidat' AND read_by_crm = 0 GROUP BY chat_email")->fetchAll();
        $outv = [];
        foreach ($rows as $r) $outv[(string) $r['chat_email']] = (int) $r['n'];
        out(['unread' => $outv]);
    }
    if ($method === 'GET' && $path === '/chat-stats') {
        // Le pouls de la chatbox pour l'écran Analyse (fenêtre de 30 jours).
        ensure_crm_chat_schema();
        $n = fn (string $sql) => (int) db()->query($sql)->fetchColumn();
        out([
            'messages30' => $n("SELECT COUNT(*) FROM crm_chat_messages WHERE created_at >= NOW() - INTERVAL 30 DAY AND sender_name <> 'Réponse automatique'"),
            'candidats30' => $n("SELECT COUNT(DISTINCT chat_email) FROM crm_chat_messages WHERE created_at >= NOW() - INTERVAL 30 DAY AND sender = 'candidat'"),
            'duCandidat30' => $n("SELECT COUNT(*) FROM crm_chat_messages WHERE created_at >= NOW() - INTERVAL 30 DAY AND sender = 'candidat'"),
            'nonLus' => $n("SELECT COUNT(*) FROM crm_chat_messages WHERE sender = 'candidat' AND read_by_crm = 0"),
        ]);
    }
    if ($method === 'GET' && preg_match('#^/chat-questions/(\d+)$#', $path, $m)) {
        ensure_crm_chat_schema();
        out(['questions' => crm_chat_stage_questions((int) $m[1])]);
    }
    if ($method === 'PUT' && preg_match('#^/chat-questions/(\d+)$#', $path, $m)) {
        ensure_crm_chat_schema();
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        $qs = array_values(array_filter(array_map(fn ($q) => trim((string) $q), (array) ($b['questions'] ?? [])), fn ($q) => $q !== ''));
        db()->prepare('REPLACE INTO crm_chat_stage_questions (stage_idx, questions) VALUES (?, ?)')
            ->execute([(int) $m[1], implode("\n", array_map(fn ($q) => mb_substr($q, 0, 500), $qs))]);
        audit_log('chat_questions_saved', 'stage', (string) $m[1], ['n' => count($qs)]);
        out(['questions' => crm_chat_stage_questions((int) $m[1])]);
    }
    if (preg_match('#^/chat/(.+)$#', $path, $m)) {
        ensure_crm_chat_schema();
        $email = strtolower(trim(rawurldecode($m[1])));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) out(['error' => 'bad_email'], 422);
        if ($method === 'POST') {
            $b = json_decode(file_get_contents('php://input') ?: 'null', true);
            $u = crm_current_user();
            $kind = (string) ($b['kind'] ?? 'text');
            // Premier non-lu d'une salve → un (seul) e-mail au candidat.
            $stU = db()->prepare("SELECT COUNT(*) FROM crm_chat_messages WHERE chat_email = ? AND sender = 'consultant' AND read_by_candidat = 0");
            $stU->execute([$email]);
            $hadUnread = (int) $stU->fetchColumn();
            if ($kind === 'dispo_request') {
                // L'agent Mr Pierre demande au candidat quand le joindre — le portail
                // affiche alors les chips jours / moments jusqu'à sa réponse.
                $qui = (string) ($u['name'] ?? 'votre consultant');
                db()->prepare("INSERT INTO crm_chat_messages (chat_email, sender, sender_name, body, kind, read_by_crm) VALUES (?, 'consultant', 'Mr Pierre', ?, 'dispo_request', 1)")
                    ->execute([$email, "$qui préfère un vrai échange de vive voix ☎️ Quand est-il le plus facile de vous joindre ? Choisissez vos jours et vos moments ci-dessous."]);
                audit_log('chat_dispo_requested', 'candidate', $email, []);
            } elseif ($kind === 'stage_questions') {
                // L'agent pose les questions configurées pour l'étape, numérotées.
                $qs = crm_chat_stage_questions((int) ($b['stageIdx'] ?? -1));
                if (!$qs) out(['error' => 'no_questions'], 422);
                $lbl = trim((string) ($b['stageLabel'] ?? ''));
                $ins = db()->prepare("INSERT INTO crm_chat_messages (chat_email, sender, sender_name, body, kind, read_by_crm) VALUES (?, 'consultant', 'Mr Pierre', ?, 'question', 1)");
                $intro = trim((string) ($u['name'] ?? '')) !== ''
                    ? $u['name'] . ' a préparé ' . (count($qs) > 1 ? count($qs) . ' petites questions' : 'une petite question') . ($lbl !== '' ? " pour l'étape « $lbl »" : '') . ' — répondez quand ça vous arrange.'
                    : 'Quelques questions pour faire avancer votre dossier — répondez quand ça vous arrange.';
                $ins->execute([$email, $intro]);
                foreach ($qs as $i => $q) $ins->execute([$email, 'Question ' . ($i + 1) . '/' . count($qs) . ' — ' . $q]);
                audit_log('chat_stage_questions_sent', 'candidate', $email, ['n' => count($qs)]);
            } else {
                $body = trim((string) ($b['body'] ?? ''));
                if ($body === '') out(['error' => 'empty_body'], 422);
                db()->prepare("INSERT INTO crm_chat_messages (chat_email, sender, sender_name, body, read_by_crm) VALUES (?, 'consultant', ?, ?, 1)")
                    ->execute([$email, mb_substr((string) ($u['name'] ?? 'Consultant'), 0, 120), mb_substr($body, 0, 4000)]);
                audit_log('chat_message_sent', 'candidate', $email, []);
            }
            // Case « prévenir par e-mail » du panneau (cochée par défaut) : e-mail
            // minimal + bouton connecté, seulement au premier non-lu de la salve.
            if (!empty($b['notify']) && $hadUnread === 0) chat_notify_candidate($email);
        } elseif ($method !== 'GET') {
            out(['error' => 'not_found'], 404);
        }
        // GET comme POST rendent le fil complet ; ouvrir le fil côté CRM
        // acquitte les messages du candidat.
        db()->prepare("UPDATE crm_chat_messages SET read_by_crm = 1 WHERE chat_email = ? AND sender = 'candidat' AND read_by_crm = 0")->execute([$email]);
        out(['messages' => crm_chat_thread($email)]);
    }

    /* --- Implantations (crm_loc_*) : back-office par point de vente --- */
    if ($method === 'GET' && $path === '/consultants') {
        // Noms des consultants actifs — pour la drop-liste « Responsable réseau »
        // (accessible à tout utilisateur connecté, contrairement à GET /users).
        $rows = db()->query('SELECT name FROM crm_users WHERE active = 1 ORDER BY name')->fetchAll(PDO::FETCH_COLUMN);
        // `equipe` : id + nom de CHAQUE compte (désactivés compris, marqués) —
        // « qui s'occupe de quelle étape » se règle par id et doit pouvoir
        // nommer un compte désactivé resté sur une étape. Ni e-mail ni rôle.
        $equipe = [];
        foreach (db()->query('SELECT id, name, active FROM crm_users ORDER BY active DESC, name')->fetchAll() as $u) {
            $equipe[] = ['id' => (int) $u['id'], 'name' => (string) $u['name'], 'active' => (int) $u['active'] === 1];
        }
        out(['consultants' => array_values(array_filter(array_map('strval', $rows))), 'equipe' => $equipe]);
    }
    if ($method === 'GET' && $path === '/implantations') {
        ensure_crm_loc_schema();
        crm_loc_seed_from_opportunities();
        $rows = db()->query('SELECT crm_loc_id, crm_loc_code, crm_loc_nom, crm_loc_ville, crm_loc_adresse, crm_loc_statut,
                crm_loc_opp_id, crm_loc_surface_totale_m2, crm_loc_ca_annuel_plan, crm_loc_investissement_total, crm_loc_date_ouverture_cible
            FROM crm_loc ORDER BY crm_loc_ville, crm_loc_code')->fetchAll();
        out(['implantations' => array_map(fn ($r) => [
            'id' => $r['crm_loc_id'], 'code' => $r['crm_loc_code'], 'nom' => $r['crm_loc_nom'],
            'ville' => (string) ($r['crm_loc_ville'] ?? ''), 'adresse' => (string) ($r['crm_loc_adresse'] ?? ''),
            'statut' => $r['crm_loc_statut'],
            // Croisement avec l'écran Emplacements : le dossier est la source
            // des chiffres, la modale d'emplacement ne les ressaisit plus.
            'oppId' => $r['crm_loc_opp_id'] !== null ? (int) $r['crm_loc_opp_id'] : null,
            'surface' => $r['crm_loc_surface_totale_m2'] !== null ? (float) $r['crm_loc_surface_totale_m2'] : null,
            'caPlan' => $r['crm_loc_ca_annuel_plan'] !== null ? (float) $r['crm_loc_ca_annuel_plan'] : null,
            'invest' => $r['crm_loc_investissement_total'] !== null ? (float) $r['crm_loc_investissement_total'] : null,
            'ouverture' => (string) ($r['crm_loc_date_ouverture_cible'] ?? ''),
        ], $rows)]);
    }
    if ($method === 'GET' && preg_match('#^/implantations/([0-9a-f-]{36})$#', $path, $m)) {
        ensure_crm_loc_schema();
        $st = db()->prepare('SELECT * FROM crm_loc WHERE crm_loc_id = ?');
        $st->execute([$m[1]]);
        $r = $st->fetch();
        if (!$r) out(['error' => 'not_found'], 404);
        $o = crm_loc_row_out($r);
        $fo = db()->prepare('SELECT * FROM crm_loc_fournisseurs WHERE crm_loc_fou_loc_id = ?');
        $fo->execute([$m[1]]);
        $o['fours'] = array_map(fn ($f) => [
            'corps' => $f['crm_loc_fou_corps'], 'entreprise' => (string) ($f['crm_loc_fou_entreprise'] ?? ''),
            'contact' => (string) ($f['crm_loc_fou_contact'] ?? ''), 'tel' => (string) ($f['crm_loc_fou_tel'] ?? ''),
            'email' => (string) ($f['crm_loc_fou_email'] ?? ''), 'devisRecu' => (bool) $f['crm_loc_fou_devis_recu'],
        ], $fo->fetchAll());
        $o['reseau'] = crm_loc_ref_out();
        $o['overrides'] = crm_loc_overrides($m[1]);
        $o['files'] = crm_loc_files($m[1]);
        // La photo de présentation de l'emplacement (Emplacements / espace candidat) : couverture du dossier.
        // … et ses études de marché (PDF de l'onglet Emplacements) : annexes du dossier complet.
        $o['oppPhoto'] = null; $o['oppMarket'] = ['pre' => null, 'full' => null];
        try {
            if (!empty($r['crm_loc_opp_id'])) {
                opp_ensure_market_columns();
                $ph = db()->prepare('SELECT photo, market_pre_file, market_full_file FROM cd_opportunities WHERE id = ?'); $ph->execute([(int) $r['crm_loc_opp_id']]);
                if ($op = $ph->fetch()) {
                    $o['oppPhoto'] = !empty($op['photo']) ? (string) $op['photo'] : null;
                    $o['oppMarket'] = ['pre' => !empty($op['market_pre_file']) ? (string) $op['market_pre_file'] : null, 'full' => !empty($op['market_full_file']) ? (string) $op['market_full_file'] : null];
                }
            }
        } catch (Throwable $e) { /* sans photo ni étude */ }
        out($o);
    }
    /* Pièce jointe du dossier (PDF seulement) : un devis, une facture. Le
       fichier vit sous /crm/uploads/implantations/<dossier>/ — hors du dépôt,
       comme les études de marché des emplacements. */
    if ($method === 'POST' && preg_match('#^/implantations/([0-9a-f-]{36})/files$#', $path, $m)) {
        ensure_crm_loc_schema();
        $st = db()->prepare('SELECT crm_loc_code FROM crm_loc WHERE crm_loc_id = ?');
        $st->execute([$m[1]]);
        $code = $st->fetchColumn();
        if ($code === false) out(['error' => 'not_found'], 404);
        if (empty($_FILES['file']) || ($_FILES['file']['error'] ?? 1) !== UPLOAD_ERR_OK) out(['error' => 'no_file', 'message' => 'Aucun fichier reçu.'], 422);
        $f = $_FILES['file'];
        $ext = strtolower(pathinfo((string) $f['name'], PATHINFO_EXTENSION));
        $key = mb_substr(trim((string) ($_POST['key'] ?? '')), 0, 80);
        // Le type se vérifie sur le CONTENU, pas seulement sur l'extension :
        // un « .pdf » renommé ne doit pas finir imprimé dans un dossier bancaire.
        $head = (string) @file_get_contents((string) $f['tmp_name'], false, null, 0, 12);
        if ($key === 'photo') {
            // Photos de l'emplacement (page du dossier) : JPEG, PNG ou WebP, reconnus à la signature.
            $sig = strncmp($head, "\xFF\xD8\xFF", 3) === 0 ? 'jpg' : (strncmp($head, "\x89PNG", 4) === 0 ? 'png' : (substr($head, 0, 4) === 'RIFF' && substr($head, 8, 4) === 'WEBP' ? 'webp' : ''));
            if ($sig === '') out(['error' => 'bad_type', 'message' => 'Photo JPEG, PNG ou WebP uniquement.'], 422);
            if ((int) $f['size'] > 8 * 1024 * 1024) out(['error' => 'too_large', 'message' => 'Photo trop volumineuse (8 Mo max).'], 422);
            $n = db()->prepare("SELECT COUNT(*) FROM crm_loc_files WHERE crm_loc_file_loc_id = ? AND crm_loc_file_key = 'photo'"); $n->execute([$m[1]]);
            if ((int) $n->fetchColumn() >= 6) out(['error' => 'too_many', 'message' => 'Six photos au plus — retirez-en une d’abord.'], 422);
            $ext = $sig;
        } else {
            if ($ext !== 'pdf' || strncmp($head, '%PDF-', 5) !== 0) out(['error' => 'bad_type', 'message' => 'PDF uniquement.'], 422);
            if ((int) $f['size'] > 15 * 1024 * 1024) out(['error' => 'too_large', 'message' => 'Fichier trop volumineux (15 Mo max).'], 422);
            if ($key !== '' && !preg_match('/^(poste|exploit):[A-Za-z0-9_]+$/', $key)) $key = '';
            $ext = 'pdf';
        }
        $dir = __DIR__ . '/../uploads/implantations/' . $m[1];
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) out(['error' => 'mkdir_failed'], 500);
        $name = bin2hex(random_bytes(6)) . '.' . $ext;
        if (!move_uploaded_file((string) $f['tmp_name'], "$dir/$name")) out(['error' => 'save_failed'], 500);
        $web = '/crm/uploads/implantations/' . $m[1] . '/' . $name;
        db()->prepare('INSERT INTO crm_loc_files (crm_loc_file_loc_id, crm_loc_file_key, crm_loc_file_name, crm_loc_file_path, crm_loc_file_size) VALUES (?,?,?,?,?)')
            ->execute([$m[1], $key, mb_substr((string) $f['name'], 0, 190), $web, (int) $f['size']]);
        audit_log('implantation_file_added', 'implantation', (string) $code, ['key' => $key, 'name' => (string) $f['name'], 'size' => (int) $f['size']]);
        out(['ok' => true, 'files' => crm_loc_files($m[1])]);
    }
    /* Légende d'une pièce (le nom affiché) — pour les photos surtout. */
    if ($method === 'PUT' && preg_match('#^/implantations/([0-9a-f-]{36})/files/(\d+)$#', $path, $m)) {
        ensure_crm_loc_schema();
        $b = body();
        $name = mb_substr(trim((string) ($b['name'] ?? '')), 0, 190);
        if ($name === '') out(['error' => 'bad_body'], 422);
        db()->prepare('UPDATE crm_loc_files SET crm_loc_file_name = ? WHERE crm_loc_file_id = ? AND crm_loc_file_loc_id = ?')->execute([$name, (int) $m[2], $m[1]]);
        out(['ok' => true, 'files' => crm_loc_files($m[1])]);
    }
    if ($method === 'DELETE' && preg_match('#^/implantations/([0-9a-f-]{36})/files/(\d+)$#', $path, $m)) {
        ensure_crm_loc_schema();
        $st = db()->prepare('SELECT * FROM crm_loc_files WHERE crm_loc_file_id = ? AND crm_loc_file_loc_id = ?');
        $st->execute([(int) $m[2], $m[1]]);
        $r = $st->fetch();
        if (!$r) out(['error' => 'not_found'], 404);
        $abs = __DIR__ . '/../uploads/implantations/' . $m[1] . '/' . basename((string) $r['crm_loc_file_path']);
        if (is_file($abs)) @unlink($abs);
        db()->prepare('DELETE FROM crm_loc_files WHERE crm_loc_file_id = ?')->execute([(int) $m[2]]);
        audit_log('implantation_file_removed', 'implantation', $m[1], ['name' => (string) $r['crm_loc_file_name']]);
        out(['ok' => true, 'files' => crm_loc_files($m[1])]);
    }

    /* ---- « 📁 Fichiers » : le Drive des projets (lib/projets.php) ----
     * Un projet = un emplacement (0 = Réseau). Les devis, photos et annexes des
     * implantations et les études de marché de l'emplacement y figurent d'office :
     * ce sont les MÊMES fichiers que les écrans Implantations et Emplacements. */
    if ($method === 'GET' && $path === '/projets') {
        proj_schema(db());
        $comptes = [];
        $ids = [0];
        try { $ids = array_merge($ids, array_map('intval', db()->query('SELECT id FROM cd_opportunities')->fetchAll(PDO::FETCH_COLUMN))); } catch (Throwable $e) {}
        foreach ($ids as $id) {
            $par = array_fill_keys(PROJ_DOSSIERS, 0); $dernierBp = '';
            foreach (proj_entrees(db(), $id, proj_uploads()) as $e) {
                $par[$e['dossier']]++;
                if ($e['dossier'] === 'bp' && $e['at'] > $dernierBp) $dernierBp = (string) $e['at'];
            }
            $total = array_sum($par);
            if ($total > 0 || $id === 0) $comptes[$id] = ['total' => $total, 'parDossier' => $par, 'dernierBp' => $dernierBp];
        }
        $sig = proj_etape_signature(db());
        $nomSig = '';
        if ($sig !== null) { try { $nomSig = (string) (db()->query('SELECT name FROM crm_stages ORDER BY position')->fetchAll(PDO::FETCH_COLUMN)[$sig] ?? ''); } catch (Throwable $e) {} }
        out(['comptes' => (object) $comptes, 'signature' => ['etape' => $sig, 'nom' => $nomSig], 'stockage' => proj_racine_ecriture() === null ? 'aucun' : 'ok']);
    }
    if ($method === 'GET' && preg_match('#^/projets/(\d+)$#', $path, $m)) {
        out(['fichiers' => proj_liste_ecran((int) $m[1])]);
    }
    /* Ouvrir / télécharger — toujours par la session : aucun fichier de projet n'a d'adresse publique. */
    if ($method === 'GET' && preg_match('#^/projets/(\d+)/voir$#', $path, $m)) {
        $ref = trim((string) ($_GET['ref'] ?? ''));
        $e = proj_trouver(db(), $ref, proj_uploads());
        if (!$e || $e['opp'] !== (int) $m[1]) out(['error' => 'not_found'], 404);
        proj_servir($e, !empty($_GET['dl']));
    }
    /* Dépôt PAR MORCEAUX (4 Mo) : un dossier de plans fait 40 à 50 Mo, bien
     * au-delà des limites PHP d'un envoi d'un seul tenant. Le dernier morceau
     * vérifie la taille et la signature du contenu, puis range le fichier. */
    if ($method === 'POST' && preg_match('#^/projets/(\d+)/depot$#', $path, $m)) {
        proj_schema(db());
        $opp = (int) $m[1];
        if ($opp > 0) {
            $st = db()->prepare('SELECT COUNT(*) FROM cd_opportunities WHERE id = ?'); $st->execute([$opp]);
            if ((int) $st->fetchColumn() === 0) out(['error' => 'not_found', 'message' => 'Emplacement introuvable.'], 404);
        }
        $id = (string) ($_POST['id'] ?? '');
        $n = (int) ($_POST['n'] ?? -1); $total = (int) ($_POST['total'] ?? 0); $taille = (int) ($_POST['taille'] ?? 0);
        $nom = mb_substr(trim(str_replace(['/', '\\', "\0"], '-', (string) ($_POST['nom'] ?? ''))), 0, 190);
        $dossier = in_array($_POST['dossier'] ?? '', PROJ_DOSSIERS, true) ? (string) $_POST['dossier'] : 'autres';
        $ext = strtolower(pathinfo($nom, PATHINFO_EXTENSION));
        if (!preg_match('/^[0-9a-f]{32}$/', $id) || $n < 0 || $total < 1 || $n >= $total || $nom === '') out(['error' => 'bad_body', 'message' => 'Envoi incomplet.'], 422);
        if (proj_mime($nom) === 'application/octet-stream') out(['error' => 'bad_type', 'message' => "Type de fichier refusé (.$ext). Acceptés : PDF, Excel, Word, PowerPoint, images, CSV, ZIP, DWG/DXF."], 422);
        if ($taille <= 0 || $taille > 200 * 1024 * 1024) out(['error' => 'too_large', 'message' => 'Fichier trop volumineux (200 Mo au plus).'], 422);
        if (empty($_FILES['morceau']) || ($_FILES['morceau']['error'] ?? 1) !== UPLOAD_ERR_OK) {
            $lim = ini_get('post_max_size') ?: '?';
            out(['error' => 'no_file', 'message' => "Morceau non reçu (limite du serveur : $lim)."], 422);
        }
        $racine = proj_racine_ecriture();
        if ($racine === null) out(['error' => 'storage', 'message' => "Le serveur ne peut pas ranger de fichiers (dossier non inscriptible)."], 500);
        $tmp = "$racine/.tmp";
        if (!is_dir($tmp)) @mkdir($tmp, 0770, true);
        $part = "$tmp/$id.part";
        if ($n === 0) {
            foreach (glob("$tmp/*.part") ?: [] as $vieux) { if (filemtime($vieux) < time() - 86400) @unlink($vieux); }
            @unlink($part);
        } elseif (!is_file($part)) {
            out(['error' => 'order', 'message' => "Envoi interrompu — recommencez le dépôt."], 409);
        }
        $morceau = (string) @file_get_contents((string) $_FILES['morceau']['tmp_name']);
        if (@file_put_contents($part, $morceau, FILE_APPEND) === false) out(['error' => 'save_failed', 'message' => "Écriture impossible sur le serveur."], 500);
        if ($n < $total - 1) out(['ok' => true, 'recu' => $n + 1]);
        clearstatcache(true, $part);
        if ((int) filesize($part) !== $taille) { @unlink($part); out(['error' => 'size', 'message' => 'Fichier incomplet à l’arrivée — recommencez.'], 422); }
        if (($pb = proj_contenu_suspect($part, $ext)) !== '') { @unlink($part); out(['error' => 'bad_type', 'message' => $pb], 422); }
        $dir = "$racine/$opp";
        if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) out(['error' => 'mkdir_failed'], 500);
        $fichier = bin2hex(random_bytes(16)) . '.' . $ext;
        if (!@rename($part, "$dir/$fichier")) out(['error' => 'save_failed', 'message' => "Rangement impossible sur le serveur."], 500);
        $vis = proj_visible_effectif($dossier, (string) ($_POST['visible'] ?? ''), $opp);
        db()->prepare('INSERT INTO crm_proj_files (opp_id, dossier, nom, chemin, mime, taille, visible, cree_par) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$opp, $dossier, $nom, "$opp/$fichier", proj_mime($nom), $taille, $vis, (string) (crm_current_user()['name'] ?? '')]);
        $ref = 'pf:' . db()->lastInsertId();
        audit_log('projet_fichier_depose', 'projet', (string) $opp, ['ref' => $ref, 'nom' => $nom, 'dossier' => $dossier, 'taille' => $taille]);
        out(['ok' => true, 'ref' => $ref, 'fichiers' => proj_liste_ecran($opp)]);
    }
    /* Renommer, changer de dossier, régler qui le voit. Pour une pièce venue
       d'une implantation ou de l'emplacement : dossier et visibilité seulement
       (le nom d'une pièce d'implantation, c'est sa légende : modifiable aussi). */
    if ($method === 'PUT' && preg_match('#^/projets/(\d+)/fichiers$#', $path, $m)) {
        proj_schema(db());
        $opp = (int) $m[1];
        $b = body();
        $ref = (string) ($b['ref'] ?? '');
        $e = null;
        foreach (proj_entrees(db(), $opp, proj_uploads()) as $x) { if ($x['ref'] === $ref) { $e = $x; break; } }
        if (!$e) out(['error' => 'not_found'], 404);
        $dossier = array_key_exists('dossier', $b) && in_array($b['dossier'], PROJ_DOSSIERS, true) ? (string) $b['dossier'] : $e['dossier'];
        $vis = proj_visible_effectif($dossier, array_key_exists('visible', $b) ? (string) $b['visible'] : $e['visible'], $opp);
        $nom = array_key_exists('nom', $b) ? mb_substr(trim(str_replace(['/', '\\', "\0"], '-', (string) $b['nom'])), 0, 190) : '';
        if (preg_match('/^pf:(\d+)$/', $ref, $mm)) {
            if ($nom !== '' && strtolower(pathinfo($nom, PATHINFO_EXTENSION)) !== strtolower(pathinfo($e['nom'], PATHINFO_EXTENSION))) $nom .= '.' . pathinfo($e['nom'], PATHINFO_EXTENSION);
            db()->prepare('UPDATE crm_proj_files SET dossier = ?, visible = ?, nom = ? WHERE id = ?')->execute([$dossier, $vis, $nom !== '' ? $nom : $e['nom'], (int) $mm[1]]);
        } else {
            db()->prepare('INSERT INTO crm_proj_meta (ref, dossier, visible) VALUES (?,?,?) ON DUPLICATE KEY UPDATE dossier = VALUES(dossier), visible = VALUES(visible)')->execute([$ref, $dossier, $vis]);
            if ($nom !== '' && preg_match('/^lf:(\d+)$/', $ref, $mm)) db()->prepare('UPDATE crm_loc_files SET crm_loc_file_name = ? WHERE crm_loc_file_id = ?')->execute([$nom, (int) $mm[1]]);
        }
        audit_log('projet_fichier_modifie', 'projet', (string) $opp, ['ref' => $ref, 'dossier' => $dossier, 'visible' => $vis]);
        out(['ok' => true, 'fichiers' => proj_liste_ecran($opp)]);
    }
    /* Supprimer : une pièce d'implantation ou une étude disparaît AUSSI de son
       écran d'origine — c'est le même fichier (l'écran le dit avant). */
    if ($method === 'DELETE' && preg_match('#^/projets/(\d+)/fichiers$#', $path, $m)) {
        $opp = (int) $m[1];
        $ref = trim((string) ($_GET['ref'] ?? ''));
        $e = null;
        foreach (proj_entrees(db(), $opp, proj_uploads()) as $x) { if ($x['ref'] === $ref) { $e = $x; break; } }
        if (!$e) out(['error' => 'not_found'], 404);
        if (preg_match('/^pf:(\d+)$/', $ref, $mm)) {
            db()->prepare('DELETE FROM crm_proj_files WHERE id = ?')->execute([(int) $mm[1]]);
        } elseif (preg_match('/^lf:(\d+)$/', $ref, $mm)) {
            db()->prepare('DELETE FROM crm_loc_files WHERE crm_loc_file_id = ?')->execute([(int) $mm[1]]);
        } elseif (preg_match('/^om:\d+:(pre|full|photo)$/', $ref, $mm)) {
            if ($mm[1] === 'photo') db()->prepare('UPDATE cd_opportunities SET photo = NULL WHERE id = ?')->execute([$opp]);
            else opp_market_clear($opp, $mm[1]);
        }
        if ($e['_disque'] !== null) @unlink((string) $e['_disque']);
        try { db()->prepare('DELETE FROM crm_proj_meta WHERE ref = ?')->execute([$ref]); } catch (Throwable $x) {}
        audit_log('projet_fichier_supprime', 'projet', (string) $opp, ['ref' => $ref, 'nom' => $e['nom']]);
        out(['ok' => true, 'fichiers' => proj_liste_ecran($opp)]);
    }

    /* Surcharges du projet : le corps REMPLACE l'ensemble (clé absente ou
       null = retour au référentiel). Un seul appel, pas de diff à maintenir. */
    if ($method === 'PUT' && preg_match('#^/implantations/([0-9a-f-]{36})/overrides$#', $path, $m)) {
        ensure_crm_loc_schema();
        $b = body();
        $in = is_array($b['overrides'] ?? null) ? $b['overrides'] : [];
        $st = db()->prepare('SELECT crm_loc_code FROM crm_loc WHERE crm_loc_id = ?');
        $st->execute([$m[1]]);
        $code = $st->fetchColumn();
        if ($code === false) out(['error' => 'not_found'], 404);
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM crm_loc_overrides WHERE crm_loc_ovr_loc_id = ?')->execute([$m[1]]);
            $ins = $pdo->prepare('INSERT INTO crm_loc_overrides (crm_loc_ovr_loc_id, crm_loc_ovr_key, crm_loc_ovr_valeur, crm_loc_ovr_unit, crm_loc_ovr_source, crm_loc_ovr_note, crm_loc_ovr_devis_no, crm_loc_ovr_fournisseur) VALUES (?,?,?,?,?,?,?,?)');
            $n = 0;
            foreach ($in as $k => $o) {
                if (!is_array($o) || !is_numeric($o['valeur'] ?? null)) continue;
                $k = mb_substr(trim((string) $k), 0, 80);
                if (!preg_match('/^(poste|exploit):[A-Za-z0-9_]+$/', $k)) continue;
                $unit = ($o['unit'] ?? 'eur') === 'pct' ? 'pct' : 'eur';
                $src = in_array($o['source'] ?? '', ['devis', 'facture', 'estimation'], true) ? $o['source'] : 'devis';
                $ins->execute([$m[1], $k, round((float) $o['valeur'], 2), $unit, $src, mb_substr(trim((string) ($o['note'] ?? '')), 0, 190) ?: null,
                    mb_substr(trim((string) ($o['devisNo'] ?? '')), 0, 80) ?: null, mb_substr(trim((string) ($o['fournisseur'] ?? '')), 0, 160) ?: null]);
                $n++;
            }
            $pdo->commit();
        } catch (Throwable $e) { $pdo->rollBack(); out(['error' => 'save_failed'], 500); }
        audit_log('implantation_overrides_saved', 'implantation', (string) $code, ['n' => $n]);
        out(['ok' => true, 'overrides' => crm_loc_overrides($m[1])]);
    }
    if ($method === 'PUT' && preg_match('#^/implantations/([0-9a-f-]{36})$#', $path, $m)) {
        ensure_crm_loc_schema();
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $st = db()->prepare('SELECT crm_loc_id FROM crm_loc WHERE crm_loc_id = ?');
        $st->execute([$m[1]]);
        if (!$st->fetchColumn()) out(['error' => 'not_found'], 404);
        $sets = []; $vals = [];
        $bools = ['parking', 'module_cafe', 'module_producteur', 'evacuation_ok', 'extraction_ok'];
        if (isset($b['v']) && is_array($b['v'])) {
            foreach (crm_loc_v_cols() as $c) {
                if (!array_key_exists($c, $b['v'])) continue;
                $val = $b['v'][$c];
                if (in_array($c, $bools, true)) $val = $val ? 1 : 0;
                elseif ($val === '' || $val === null) $val = null;
                $sets[] = "crm_loc_$c = ?"; $vals[] = is_array($val) ? json_encode($val, JSON_UNESCAPED_UNICODE) : $val;
            }
        }
        $u = crm_current_user();
        $sets[] = 'crm_loc_updated_by = ?'; $vals[] = mb_substr((string) ($u['name'] ?? ''), 0, 160);
        $vals[] = $m[1];
        db()->prepare('UPDATE crm_loc SET ' . implode(', ', $sets) . ' WHERE crm_loc_id = ?')->execute($vals);
        if (isset($b['fours']) && is_array($b['fours'])) {
            db()->prepare('DELETE FROM crm_loc_fournisseurs WHERE crm_loc_fou_loc_id = ?')->execute([$m[1]]);
            $ins = db()->prepare('INSERT INTO crm_loc_fournisseurs (crm_loc_fou_loc_id, crm_loc_fou_corps, crm_loc_fou_entreprise, crm_loc_fou_contact, crm_loc_fou_tel, crm_loc_fou_email, crm_loc_fou_devis_recu) VALUES (?,?,?,?,?,?,?)');
            foreach ($b['fours'] as $f) {
                if (!is_array($f) || empty($f['corps'])) continue;
                $ins->execute([$m[1], mb_substr((string) $f['corps'], 0, 60),
                    trim((string) ($f['entreprise'] ?? '')) ?: null, trim((string) ($f['contact'] ?? '')) ?: null,
                    trim((string) ($f['tel'] ?? '')) ?: null, trim((string) ($f['email'] ?? '')) ?: null,
                    !empty($f['devisRecu']) ? 1 : 0]);
            }
        }
        audit_log('implantation_saved', 'implantation', $m[1], []);
        crm_loc_sync_opp($m[1]);   // l'emplacement public suit le dossier
        out(['ok' => true]);
    }
    if ($method === 'GET' && $path === '/implantations-ref') {
        ensure_crm_loc_schema();
        out(crm_loc_ref_out());
    }
    /* Simulateur → CRM : publier fige le scénario calculé sur la fiche (étape 3). */
    if ($method === 'POST' && preg_match('#^/implantations/([0-9a-f-]{36})/publier$#', $path, $m)) {
        ensure_crm_loc_schema();
        $st = db()->prepare('SELECT * FROM crm_loc WHERE crm_loc_id = ?');
        $st->execute([$m[1]]);
        $r = $st->fetch();
        if (!$r) out(['error' => 'not_found'], 404);
        $sim = crm_loc_simuler($r);
        $u = crm_current_user();
        db()->prepare('UPDATE crm_loc SET crm_loc_investissement_total = ?, crm_loc_credit_montant = ?, crm_loc_leasing_montant = ?, crm_loc_apport_exige = ?, crm_loc_pret_marque = ?, crm_loc_charge_mensuelle = ?, crm_loc_taux_endettement = ?, crm_loc_scenario_publie_at = NOW(), crm_loc_updated_by = ? WHERE crm_loc_id = ?')
            ->execute([$sim['investissement_total'], $sim['credit_montant'], $sim['leasing_montant'], $sim['apport_exige'], $sim['pret_marque'], $sim['charge_mensuelle'], $sim['taux_endettement'], mb_substr((string) ($u['name'] ?? ''), 0, 160), $m[1]]);
        audit_log('implantation_scenario_published', 'implantation', (string) $r['crm_loc_code'], $sim);
        crm_loc_sync_opp($m[1]);   // l'investissement publié suit sur l'emplacement
        $sim['scenario_publie_at'] = date('Y-m-d H:i:s');
        out(['ok' => true, 'sim' => $sim]);
    }
    /* CRM → simulateur : le contrat JSON complet et effectif d'une implantation
       (fiche + référentiel + catalogue + scénario calculé) — lu par le
       microservice de calcul et par l'espace candidat. */
    if ($method === 'GET' && preg_match('#^/implantations/([0-9a-f-]{36})/simulateur$#', $path, $m)) {
        ensure_crm_loc_schema();
        $st = db()->prepare('SELECT * FROM crm_loc WHERE crm_loc_id = ?');
        $st->execute([$m[1]]);
        $r = $st->fetch();
        if (!$r) out(['error' => 'not_found'], 404);
        $o = crm_loc_row_out($r);
        out([
            'implantation' => $o['v'],
            'scenarioPublie' => $o['sim'],
            'resultatCalcule' => crm_loc_simuler($r),
            'reseau' => crm_loc_ref_out(),
        ]);
    }
    /* Catalogue des postes (base de l'investissement) — édition réservée aux admins. */
    if ($method === 'PUT' && preg_match('#^/implantations-postes/([a-z_]{2,60})$#', $path, $m)) {
        ensure_crm_loc_schema();
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $sets = []; $vals = [];
        if (array_key_exists('apportPct', $b)) { $sets[] = 'crm_loc_refp_apport_pct = ?'; $vals[] = (float) $b['apportPct']; }
        if (array_key_exists('confrontable', $b)) { $sets[] = 'crm_loc_refp_confrontable = ?'; $vals[] = !empty($b['confrontable']) ? 1 : 0; }
        if (array_key_exists('echelle', $b)) { $sets[] = 'crm_loc_refp_echelle = ?'; $vals[] = max(0, (float) $b['echelle']); }
        if (array_key_exists('financement', $b) && in_array($b['financement'], ['credit', 'leasing'], true)) { $sets[] = 'crm_loc_refp_financement = ?'; $vals[] = $b['financement']; }
        if ($sets) {
            $vals[] = $m[1];
            db()->prepare('UPDATE crm_loc_ref_postes SET ' . implode(', ', $sets) . ' WHERE crm_loc_refp_code = ?')->execute($vals);
            audit_log('implantation_poste_saved', 'implantation', $m[1], array_keys($b));
        }
        out(crm_loc_ref_out());
    }
    if ($method === 'POST' && $path === '/implantations-lignes') {
        ensure_crm_loc_schema();
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b) || empty($b['poste'])) out(['error' => 'bad_body'], 422);
        $ok = db()->prepare('SELECT crm_loc_refp_code FROM crm_loc_ref_postes WHERE crm_loc_refp_code = ?');
        $ok->execute([(string) $b['poste']]);
        if (!$ok->fetchColumn()) out(['error' => 'poste_inconnu'], 422);
        db()->prepare('INSERT INTO crm_loc_ref_lignes (crm_loc_refl_poste, crm_loc_refl_produit, crm_loc_refl_modele, crm_loc_refl_fournisseur, crm_loc_refl_qty, crm_loc_refl_prix_net) VALUES (?,?,?,?,?,?)')
            ->execute([(string) $b['poste'], mb_substr(trim((string) ($b['produit'] ?? 'Nouvelle ligne')) ?: 'Nouvelle ligne', 0, 190),
                trim((string) ($b['modele'] ?? '')) ?: null,
                trim((string) ($b['fournisseur'] ?? '')) ?: null,
                max(0, (float) ($b['qty'] ?? 1)), (float) ($b['prixNet'] ?? 0)]);
        audit_log('implantation_ligne_added', 'implantation', (string) $b['poste'], []);
        out(crm_loc_ref_out());
    }
    if ($method === 'PUT' && preg_match('#^/implantations-lignes/(\d+)$#', $path, $m)) {
        ensure_crm_loc_schema();
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $sets = []; $vals = [];
        if (array_key_exists('produit', $b)) { $sets[] = 'crm_loc_refl_produit = ?'; $vals[] = mb_substr(trim((string) $b['produit']) ?: 'Ligne', 0, 190); }
        if (array_key_exists('modele', $b)) { $sets[] = 'crm_loc_refl_modele = ?'; $vals[] = mb_substr(trim((string) $b['modele']), 0, 160) ?: null; }
        if (array_key_exists('fournisseur', $b)) { $sets[] = 'crm_loc_refl_fournisseur = ?'; $vals[] = trim((string) $b['fournisseur']) ?: null; }
        if (array_key_exists('qty', $b)) { $sets[] = 'crm_loc_refl_qty = ?'; $vals[] = max(0, (float) $b['qty']); }
        if (array_key_exists('prixNet', $b)) { $sets[] = 'crm_loc_refl_prix_net = ?'; $vals[] = (float) $b['prixNet']; }
        if ($sets) { $vals[] = (int) $m[1]; db()->prepare('UPDATE crm_loc_ref_lignes SET ' . implode(', ', $sets) . ' WHERE crm_loc_refl_id = ?')->execute($vals); }
        out(crm_loc_ref_out());
    }
    if ($method === 'DELETE' && preg_match('#^/implantations-lignes/(\d+)$#', $path, $m)) {
        ensure_crm_loc_schema();
        db()->prepare('DELETE FROM crm_loc_ref_lignes WHERE crm_loc_refl_id = ?')->execute([(int) $m[1]]);
        audit_log('implantation_ligne_deleted', 'implantation', $m[1], []);
        out(crm_loc_ref_out());
    }
    /* Structure du compte de résultat réseau — remplacée d'un bloc. */
    if ($method === 'PUT' && $path === '/implantations-pnl') {
        ensure_crm_loc_schema();
        $b = body();
        $pnl = crm_loc_pnl_clean($b['pnl'] ?? null);
        if (!$pnl) out(['error' => 'bad_body', 'message' => 'Il faut au moins une rubrique.'], 422);
        setting_put('impl_pnl', json_encode($pnl, JSON_UNESCAPED_UNICODE));
        $u = crm_current_user();
        audit_log('implantation_pnl_saved', 'referentiel', 'compte de résultat', ['items' => count($pnl['items'])], $u);
        out(crm_loc_ref_out());
    }
    if ($method === 'PUT' && $path === '/implantations-ref') {
        ensure_crm_loc_schema();
        // Édition ouverte à tous les utilisateurs connectés (décision client,
        // comme le catalogue des postes) — updated_by et l'audit tracent qui.
        $u = crm_current_user();
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b) || !is_array($b['ref'] ?? null)) out(['error' => 'bad_body'], 422);
        $sets = []; $vals = [];
        foreach (crm_loc_ref_keys() as $c) {
            if (!array_key_exists($c, $b['ref'])) continue;
            $sets[] = "crm_loc_ref_$c = ?"; $vals[] = (float) $b['ref'][$c];
        }
        foreach (['formation_cout' => 'num', 'formation_dette_pct' => 'num', 'formation_option' => 'str'] as $c => $t) {
            if (!array_key_exists($c, $b['ref'])) continue;
            $sets[] = "crm_loc_ref_$c = ?"; $vals[] = $t === 'num' ? (float) $b['ref'][$c] : mb_substr((string) $b['ref'][$c], 0, 40);
        }
        if ($sets) {
            $sets[] = 'crm_loc_ref_updated_by = ?'; $vals[] = mb_substr((string) ($u['name'] ?? ''), 0, 160);
            db()->prepare('UPDATE crm_loc_ref SET ' . implode(', ', $sets) . ' WHERE crm_loc_ref_id = 1')->execute($vals);
            audit_log('implantation_ref_saved', 'implantation', 'reseau', array_keys($b['ref']));
        }
        out(crm_loc_ref_out());
    }

    /* --- Web Push (abonnements navigateur) --- */
    if ($method === 'GET' && $path === '/push/key') {
        $v = push_vapid();
        out(['key' => $v['pub'] ?? '']);
    }
    if ($method === 'POST' && $path === '/push/subscribe') {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        $ep = is_array($b) ? trim((string) ($b['endpoint'] ?? '')) : '';
        if ($ep === '') out(['error' => 'bad_body'], 422);
        $p256 = (string) ($b['keys']['p256dh'] ?? ''); $auth = (string) ($b['keys']['auth'] ?? '');
        $st = db()->prepare('SELECT id FROM crm_push_subs WHERE endpoint = ?'); $st->execute([$ep]);
        if ($st->fetchColumn()) db()->prepare('UPDATE crm_push_subs SET p256dh = ?, auth = ? WHERE endpoint = ?')->execute([$p256, $auth, $ep]);
        else db()->prepare('INSERT INTO crm_push_subs (endpoint, p256dh, auth) VALUES (?,?,?)')->execute([$ep, $p256, $auth]);
        out(['ok' => true]);
    }
    if ($method === 'POST' && $path === '/push/test') {
        out(['ok' => true, 'sent' => webpush_broadcast()]);
    }

    if ($method === 'GET' && ($path === '/state' || $path === '/')) {
        // Rafraîchissement à blanc : l'écran redemande tout l'état chaque fois
        // que l'onglet reprend le focus, et le plus souvent rien n'a changé —
        // plusieurs centaines de kilo-octets pour rien, à chaque aller-retour.
        // Si le navigateur annonce la révision qu'il détient et qu'elle est la
        // nôtre, on répond « rien de neuf » en quelques octets.
        // Une fiche NOUVELLE créée hors CRM (page franchise, formulaire Meta)
        // n'avance que `state_seen`, pas `state_rev` : elle ne peut rien
        // écraser, inutile de faire échouer l'enregistrement d'un onglet
        // ouvert. Mais elle doit s'afficher : « rien de neuf » exige donc les
        // deux compteurs. Navigateur qui n'envoie pas `seen` = ancien
        // comportement (révision seule).
        // L'arrêt groupé B2B Halle passe aussi ici : un onglet resté ouvert
        // n'appelle que ce contrôle, la reprise attendrait sinon un rechargement.
        crm_arret_b2b_halle_2026_10();
        crm_opp_noms_2026_10();
        if (isset($_GET['rev']) && $_GET['rev'] !== '') {
            $ici = (int) (setting('state_rev') ?? 0);
            $vu = (int) (setting('state_seen') ?? 0);
            $seenOk = !isset($_GET['seen']) || (int) $_GET['seen'] === $vu;
            if ((int) $_GET['rev'] === $ici && $seenOk) out(['unchanged' => true, 'rev' => $ici, 'seen' => $vu]);
        }
        out(read_state());
    }
    if ($method === 'GET' && $path === '/search') {
        out(crm_search((string) ($_GET['q'] ?? '')));
    }
    if ($method === 'PUT' && $path === '/state') {
        $body = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($body)) out(['error' => 'bad_body'], 422);
        $rev = write_state($body);
        audit_log('state_saved', 'crm', '', ['stages' => count($body['stages'] ?? []), 'candidates' => count($body['candidates'] ?? [])]);
        out(['ok' => true, 'rev' => $rev]);
    }

    /* --- Réindexation des étapes : garde annexes et micro-modules alignés ---
     * crm_stage_files et crm_stage_modules référencent l'étape par sa POSITION.
     * Déplacer ou supprimer une étape doit donc décaler ces lignes, sinon les
     * annexes et modules d'une étape se retrouvent sur une autre. Les documents
     * reçus (crm_candidate_docs) suivent le cycle /state (clés docState), remappées
     * côté navigateur. */
    if ($method === 'POST' && $path === '/stages/remap') {
        ensure_stage_modules_schema();
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $op = (string) ($b['op'] ?? '');
        $tables = ['crm_stage_files', 'crm_stage_modules'];
        $TMP = 100000;   // sentinelle hors plage (les colonnes sont UNSIGNED)
        try {
            if ($op === 'move') {
                $from = max(0, (int) ($b['from'] ?? -1));
                $to   = max(0, (int) ($b['to'] ?? -1));
                if ($from === $to) out(['ok' => true]);
                foreach ($tables as $t) {
                    db()->prepare("UPDATE $t SET stage_idx = ? WHERE stage_idx = ?")->execute([$TMP, $from]);
                    db()->prepare("UPDATE $t SET stage_idx = ? WHERE stage_idx = ?")->execute([$from, $to]);
                    db()->prepare("UPDATE $t SET stage_idx = ? WHERE stage_idx = ?")->execute([$to, $TMP]);
                }
                audit_log('stages_reordered', 'stage', '', ['from' => $from, 'to' => $to]);
            } elseif ($op === 'delete') {
                $idx = max(0, (int) ($b['idx'] ?? -1));
                foreach ($tables as $t) {
                    db()->prepare("DELETE FROM $t WHERE stage_idx = ?")->execute([$idx]);
                    db()->prepare("UPDATE $t SET stage_idx = stage_idx - 1 WHERE stage_idx > ?")->execute([$idx]);
                }
                audit_log('stage_deleted', 'stage', '', ['idx' => $idx]);
            } else {
                out(['error' => 'bad_op'], 422);
            }
        } catch (Throwable $e) { error_log('crm remap: ' . $e->getMessage()); out(['error' => 'remap_failed'], 500); }
        out(['ok' => true]);
    }

    /* --- Photo du candidat (client, oct. 2026 : « rajouter dans le formulaire
     * la demande de photo ; s'il ne la met pas, le recruteur doit pouvoir la
     * mettre via la fiche ») — une par fiche (crm_cand_photos), désignée par
     * son NOM (la clé du navigateur). Donnée personnelle : servie seulement à
     * une session, jamais par une adresse publique. GET = l'image, POST
     * {nom, data: "data:image/…;base64,…"} = déposer / remplacer, DELETE = retirer. --- */
    if ($path === '/candidates/photo' && in_array($method, ['GET', 'POST', 'DELETE'], true)) {
        $pdo = db();
        form_photo_schema($pdo);
        $b = [];
        if ($method === 'POST') {
            $b = json_decode(file_get_contents('php://input') ?: 'null', true);
            if (!is_array($b)) out(['error' => 'bad_body'], 422);
        }
        $nom = trim((string) ($method === 'POST' ? ($b['nom'] ?? '') : ($_GET['nom'] ?? '')));
        $st = $pdo->prepare('SELECT id, email FROM crm_candidates WHERE name = ? LIMIT 1');
        $st->execute([$nom]);
        $c = $st->fetch();
        if (!$c) out(['error' => 'not_found'], 404);
        $id = (int) $c['id'];
        $em = strtolower(trim((string) ($c['email'] ?? '')));
        if ($method === 'GET') {
            $q = $pdo->prepare('SELECT mime, data FROM crm_cand_photos WHERE cand_id = ? OR (cand_id IS NULL AND email = ? AND ? <> \'\')
                                ORDER BY (cand_id IS NULL), id DESC LIMIT 1');
            $q->execute([$id, $em, $em]);
            $ph = $q->fetch();
            if (!$ph) out(['error' => 'not_found'], 404);
            header('Content-Type: ' . (string) $ph['mime']);
            header('Cache-Control: private, max-age=86400');
            header('X-Content-Type-Options: nosniff');
            echo $ph['data'];
            exit;
        }
        $u = crm_current_user();
        if ($method === 'DELETE') {
            $pdo->prepare('DELETE FROM crm_cand_photos WHERE cand_id = ? OR (cand_id IS NULL AND email = ? AND ? <> \'\')')->execute([$id, $em, $em]);
            $pdo->exec("INSERT INTO crm_settings (skey, svalue) VALUES ('state_seen', '1') ON DUPLICATE KEY UPDATE svalue = CAST(svalue AS UNSIGNED) + 1");
            audit_log('cand_photo_retiree', 'candidate', $nom, []);
            out(['ok' => true]);
        }
        $img = form_photo_decoder((string) ($b['data'] ?? ''));
        if (!$img) out(['error' => 'image', 'message' => 'Image non reconnue : une photo JPEG, PNG ou WebP de 6 Mo au plus.'], 422);
        if (!form_photo_enregistrer($pdo, $id, $em, $img[0], $img[1], 'crm', (string) ($u['name'] ?? $u['email'] ?? 'Consultant'))) {
            out(['error' => 'save_failed', 'message' => "La photo n'a pas pu être enregistrée."], 500);
        }
        audit_log('cand_photo_deposee', 'candidate', $nom, ['taille' => strlen($img[1])]);
        $at = (string) ($pdo->query('SELECT NOW()')->fetchColumn() ?: '');
        out(['ok' => true, 'at' => $at]);
    }

    /* --- Renommer un candidat : le nom est la clé de rattachement des
     * rendez-vous, messages et documents — on re-pointe tout d'un bloc, puis
     * on bump la révision pour que les autres onglets rechargent. Le fiche
     * elle-même est renommée ici aussi : sans e-mail, un candidat renommé
     * seulement côté navigateur serait dupliqué par la préservation des
     * orphelins au prochain enregistrement complet. --- */
    if ($method === 'POST' && $path === '/candidates/rename') {
        ensure_crm_marketing_schema();
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $old = trim((string) ($b['oldName'] ?? ''));
        $new = mb_substr(trim((string) ($b['newName'] ?? '')), 0, 160);
        $first = mb_substr(trim((string) ($b['firstName'] ?? '')), 0, 120);
        $last = mb_substr(trim((string) ($b['lastName'] ?? '')), 0, 120);
        if ($old === '' || $new === '') out(['error' => 'name_required'], 422);
        try {
            db()->prepare('UPDATE crm_candidates SET name = ?, first_name = ?, last_name = ? WHERE name = ?')
                ->execute([$new, $first, $last, $old]);
            if ($new !== $old) {
                foreach (['crm_appointments', 'crm_messages', 'crm_documents', 'crm_doc_valeurs'] as $t) {
                    try { db()->prepare("UPDATE $t SET prospect = ? WHERE prospect = ?")->execute([$new, $old]); } catch (Throwable $e) { /* table absente */ }
                }
                // Les rappels aussi (colonne `candidate`) : restés sur l'ancien
                // nom, ils ne se rattachaient plus à aucune fiche — absents de
                // « À traiter », de la colonne Rappel et de la fiche : le rappel
                // était perdu sans un mot.
                try { db()->prepare('UPDATE crm_reminders SET candidate = ? WHERE candidate = ?')->execute([$new, $old]); } catch (Throwable $e) { /* table absente */ }
            }
            crm_bump_state_rev();
            audit_log('candidate_renamed', 'candidate', $new, ['from' => $old]);
            out(['ok' => true, 'rev' => (int) (setting('state_rev') ?? 0)]);
        } catch (Throwable $e) {
            error_log('crm rename: ' . $e->getMessage());
            out(['error' => 'server_error'], 500);
        }
    }

    /* --- Accès à l'espace candidat : ouvre le compte et rend un mot de passe
     * temporaire, pour remplir la variable {mdp} de l'e-mail d'accueil.
     * Chaque appel remet un mot de passe neuf : un e-mail d'accueil renvoyé
     * annule le précédent. Réservé aux consultants connectés (route située
     * après require_crm_auth). */
    /* --- Lien de connexion directe vers l'espace candidat.
     *
     * Différence essentielle avec /candidates/portal-access : celui-ci
     * RÉINITIALISE le mot de passe à chaque appel. Ici, on n'y touche pas — le
     * candidat garde le sien, et celui qui n'en a pas encore s'en choisira un
     * à l'arrivée. C'est ce qui permet de mettre le lien dans un e-mail d'étape
     * sans casser l'accès de quelqu'un qui s'était déjà organisé.
     *
     * Le jeton n'est stocké que haché (cd_password_resets, kind='link'), avec
     * la même mécanique d'expiration que les codes du portail. --- */
    if ($method === 'POST' && $path === '/candidates/direct-link') {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $email = strtolower(trim((string) ($b['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) out(['error' => 'email_invalid'], 422);
        $days = max(1, min(60, (int) ($b['days'] ?? 14)));
        $c = null;
        try {
            $st = db()->prepare('SELECT first_name, last_name, name, zone FROM crm_candidates WHERE email = ? ORDER BY id DESC LIMIT 1');
            $st->execute([$email]);
            $c = $st->fetch() ?: null;
        } catch (Throwable $e) { /* fiche absente : on se rabat sur le corps */ }
        $first = trim((string) ($c['first_name'] ?? '')) ?: trim((string) ($b['firstName'] ?? ''));
        $last  = trim((string) ($c['last_name'] ?? ''))  ?: trim((string) ($b['lastName'] ?? ''));
        if ($first === '' && $last === '') {
            $whole = trim((string) ($c['name'] ?? '')) ?: trim((string) ($b['name'] ?? ''));
            $sp = mb_strpos($whole, ' ');
            $first = $sp === false ? $whole : mb_substr($whole, 0, $sp);
            $last  = $sp === false ? '' : trim(mb_substr($whole, $sp + 1));
        }
        try {
            crm_ensure_portal_resets();
            $st = db()->prepare('SELECT id FROM cd_candidates WHERE email = ? LIMIT 1');
            $st->execute([$email]);
            $pid = (int) ($st->fetchColumn() ?: 0);
            if ($pid <= 0) {
                if ($first === '' && $last === '') out(['error' => 'name_required'], 422);
                // Compte créé SANS mot de passe : le candidat le choisira à sa
                // première visite. Un mot de passe aléatoire qu'il ne connaît
                // pas ne servirait qu'à lui bloquer la porte plus tard.
                db()->prepare(
                    'INSERT INTO cd_candidates
                       (first_name,last_name,email,password_hash,zone,level,current_step,completion,applied_on,interlocutor)
                     VALUES (?,?,?,\'\',?,1,1,20,CURDATE(),?)'
                )->execute([
                    mb_substr($first, 0, 80), mb_substr($last, 0, 80), $email,
                    mb_substr(trim((string) ($c['zone'] ?? '')) ?: 'En attente', 0, 120),
                    mb_substr((string) (crm_current_user()['name'] ?? 'Pierre Boseret'), 0, 120),
                ]);
                $pid = (int) db()->lastInsertId();
            }
            $tok = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            db()->prepare('INSERT INTO cd_password_resets (candidate_id, code_hash, expires_at, request_ip, kind)
                           VALUES (?,?,(NOW() + INTERVAL ? DAY),?,\'link\')')
                ->execute([$pid, crm_link_hash($tok), $days, $_SERVER['REMOTE_ADDR'] ?? null]);
        } catch (Throwable $e) {
            error_log('crm direct-link: ' . $e->getMessage());
            out(['error' => 'link_failed'], 500);
        }
        audit_log('portal_direct_link', 'candidate', $email, ['days' => $days]);
        out(['ok' => true, 'link' => rtrim(crm_portal_url(), '/') . '/#acces=' . $tok, 'days' => $days]);
    }

    if ($method === 'POST' && $path === '/candidates/portal-access') {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $email = strtolower(trim((string) ($b['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) out(['error' => 'email_invalid'], 422);
        // On reprend l'identité de la fiche CRM : le compte portail doit porter
        // le même nom et la même localisation que le suivi.
        $c = null;
        try {
            $st = db()->prepare('SELECT first_name, last_name, name, zone FROM crm_candidates WHERE email = ? ORDER BY id DESC LIMIT 1');
            $st->execute([$email]);
            $c = $st->fetch() ?: null;
        } catch (Throwable $e) { /* fiche absente : on se rabat sur le corps de la requête */ }
        $first = trim((string) ($c['first_name'] ?? '')) ?: trim((string) ($b['firstName'] ?? ''));
        $last  = trim((string) ($c['last_name'] ?? ''))  ?: trim((string) ($b['lastName'] ?? ''));
        if ($first === '' && $last === '') {
            $whole = trim((string) ($c['name'] ?? '')) ?: trim((string) ($b['name'] ?? ''));
            $sp = mb_strpos($whole, ' ');
            $first = $sp === false ? $whole : mb_substr($whole, 0, $sp);
            $last  = $sp === false ? '' : trim(mb_substr($whole, $sp + 1));
        }
        if ($first === '' && $last === '') out(['error' => 'name_required'], 422);
        $zone = mb_substr(trim((string) ($c['zone'] ?? '')) ?: trim((string) ($b['zone'] ?? '')), 0, 120);
        $pw = crm_temp_password();
        $u = crm_current_user();
        try {
            $st = db()->prepare('SELECT id FROM cd_candidates WHERE email = ? LIMIT 1');
            $st->execute([$email]);
            $pid = $st->fetchColumn();
            if ($pid) {
                db()->prepare('UPDATE cd_candidates SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($pw, PASSWORD_BCRYPT), (int) $pid]);
                $created = false;
            } else {
                db()->prepare(
                    'INSERT INTO cd_candidates
                       (first_name,last_name,email,password_hash,zone,level,current_step,completion,applied_on,interlocutor)
                     VALUES (?,?,?,?,?,1,1,20,CURDATE(),?)'
                )->execute([
                    mb_substr($first, 0, 80), mb_substr($last, 0, 80), $email,
                    password_hash($pw, PASSWORD_BCRYPT),
                    $zone !== '' ? $zone : 'En attente',
                    mb_substr((string) ($u['name'] ?? 'Pierre Boseret'), 0, 120),
                ]);
                $created = true;
            }
        } catch (Throwable $e) {
            error_log('crm portal-access: ' . $e->getMessage());
            out(['error' => 'portal_account_failed'], 500);
        }
        // Le mot de passe n'est pas journalisé : la trace note seulement qu'un
        // accès a été délivré, et par qui.
        audit_log('portal_access_issued', 'candidate', $email, ['created' => $created]);
        out(['ok' => true, 'password' => $pw, 'portalUrl' => crm_portal_url(), 'created' => $created]);
    }

    /* --- Bibliothèque de formulaires du parcours ------------------------
     * Un formulaire = une liste de questions. On l'enregistre en bloc (comme
     * les étapes) : le navigateur envoie l'état complet, le serveur remplace. */
    if ($method === 'GET' && $path === '/forms') {
        out(['forms' => forms_all(isset($_GET['all']))]);
    }
    if ($method === 'POST' && $path === '/forms') {
        ensure_forms_schema();
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $name = mb_substr(trim((string) ($b['name'] ?? '')), 0, 160);
        if ($name === '') out(['error' => 'name_required'], 422);
        $u = crm_current_user();
        $pos = (int) db()->query('SELECT COALESCE(MAX(position),0)+1 FROM crm_forms')->fetchColumn();
        db()->prepare('INSERT INTO crm_forms (position, name, intro, created_by) VALUES (?,?,?,?)')
            ->execute([$pos, $name, mb_substr(trim((string) ($b['intro'] ?? '')), 0, 500), mb_substr((string) ($u['name'] ?? ''), 0, 160)]);
        $id = (int) db()->lastInsertId();
        if (isset($b['fields']) && is_array($b['fields'])) form_replace_fields($id, $b['fields']);
        audit_log('form_created', 'form', $name);
        foreach (forms_all(true) as $f) if ($f['id'] === $id) out(['form' => $f]);
        out(['error' => 'not_found'], 404);
    }
    if ($method === 'PUT' && preg_match('#^/forms/(\d+)$#', $path, $mm)) {
        ensure_forms_schema();
        $fid = (int) $mm[1];
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $cur = db()->query('SELECT * FROM crm_forms WHERE id = ' . $fid)->fetch();
        if (!$cur) out(['error' => 'not_found'], 404);
        $name = array_key_exists('name', $b) ? mb_substr(trim((string) $b['name']), 0, 160) : (string) $cur['name'];
        if ($name === '') out(['error' => 'name_required'], 422);
        db()->prepare('UPDATE crm_forms SET name = ?, intro = ?, archived = ? WHERE id = ?')->execute([
            $name,
            array_key_exists('intro', $b) ? mb_substr(trim((string) $b['intro']), 0, 500) : (string) $cur['intro'],
            array_key_exists('archived', $b) ? (!empty($b['archived']) ? 1 : 0) : (int) $cur['archived'],
            $fid,
        ]);
        if (isset($b['fields']) && is_array($b['fields'])) form_replace_fields($fid, $b['fields']);
        audit_log('form_updated', 'form', $name, ['fields' => isset($b['fields']) && is_array($b['fields']) ? count($b['fields']) : null]);
        foreach (forms_all(true) as $f) if ($f['id'] === $fid) out(['form' => $f]);
        out(['error' => 'not_found'], 404);
    }
    if ($method === 'DELETE' && preg_match('#^/forms/(\d+)$#', $path, $mm)) {
        ensure_forms_schema();
        $fid = (int) $mm[1];
        $cur = db()->query('SELECT name FROM crm_forms WHERE id = ' . $fid)->fetch();
        if (!$cur) out(['error' => 'not_found'], 404);
        // Un formulaire encore rattaché à une étape ne disparaît pas en silence.
        ensure_stage_modules_schema();
        $used = [];
        foreach (db()->query("SELECT stage_idx, config FROM crm_stage_modules WHERE module_key = 'questionnaire'")->fetchAll() as $m) {
            $cfg = $m['config'] ? json_decode((string) $m['config'], true) : null;
            if (is_array($cfg) && (int) ($cfg['formId'] ?? 0) === $fid) $used[] = (int) $m['stage_idx'] + 1;
        }
        if ($used) {
            out(['error' => 'form_in_use', 'stages' => $used,
                 'message' => 'Ce formulaire est rattaché à l\'étape ' . implode(', ', $used) . '. Détachez-le avant de le supprimer.'], 409);
        }
        db()->prepare('DELETE FROM crm_form_fields WHERE form_id = ?')->execute([$fid]);
        db()->prepare('DELETE FROM crm_forms WHERE id = ?')->execute([$fid]);
        audit_log('form_deleted', 'form', (string) $cur['name']);
        out(['ok' => true]);
    }

    /* --- Réponses d'un candidat aux formulaires du parcours -------------- */
    if ($method === 'GET' && $path === '/forms/answers') {
        ensure_forms_schema();
        $email = strtolower(trim((string) ($_GET['email'] ?? '')));
        if ($email === '') out(['answers' => []]);
        try {
            db()->exec(
                'CREATE TABLE IF NOT EXISTS crm_form_answers (
                   id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                   form_id      INT UNSIGNED NOT NULL,
                   field_id     INT UNSIGNED NOT NULL,
                   email        VARCHAR(190) NOT NULL,
                   value        TEXT         NULL,
                   submitted_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
                   UNIQUE KEY uq_answer (form_id, field_id, email),
                   KEY idx_answers_email (email)
                 ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
            );
            // Une ligne par question répondue, regroupée ensuite par formulaire.
            $st = db()->prepare(
                'SELECT a.form_id, a.field_id, a.value, a.submitted_at,
                        f.name AS form_name, ff.label, ff.position, ff.ftype
                   FROM crm_form_answers a
                   JOIN crm_forms f       ON f.id  = a.form_id
                   JOIN crm_form_fields ff ON ff.id = a.field_id
                  WHERE a.email = ?
                  ORDER BY f.position, f.id, ff.position, ff.id'
            );
            $st->execute([$email]);
        } catch (Throwable $e) { out(['answers' => []]); }
        $byForm = [];
        foreach ($st->fetchAll() as $r) {
            $fid = (int) $r['form_id'];
            if (!isset($byForm[$fid])) {
                $byForm[$fid] = ['formId' => $fid, 'formName' => (string) $r['form_name'], 'submittedAt' => (string) $r['submitted_at'], 'answers' => []];
            }
            // La fiche affiche la date du dernier envoi du formulaire.
            if ((string) $r['submitted_at'] > $byForm[$fid]['submittedAt']) $byForm[$fid]['submittedAt'] = (string) $r['submitted_at'];
            $byForm[$fid]['answers'][] = ['label' => (string) $r['label'], 'value' => (string) ($r['value'] ?? ''), 'ftype' => (string) $r['ftype']];
        }
        out(['answers' => array_values($byForm)]);
    }

    /* --- Dépouillement pondéré d'un contact -----------------------------
     * Ce que voit le consultant en cliquant sur la pastille de priorité :
     * question par question, la réponse donnée, ce qu'elle rapporte et le
     * maximum de la question — puis le total et le palier qui en découle.
     * Lecture seule : on relit un score, on ne reclasse personne. */
    if ($method === 'GET' && $path === '/forms/score') {
        ensure_forms_schema();
        ensure_crm_marketing_schema();
        $email = strtolower(trim((string) ($_GET['email'] ?? '')));
        $tiers = array_map(fn ($t) => [
            'code' => (string) $t['code'], 'label' => (string) $t['label'],
            'minScore' => (int) $t['minScore'], 'range' => (string) $t['range'], 'action' => (string) $t['action'],
        ], priority_tiers());
        if ($email === '') out(['forms' => [], 'tiers' => $tiers, 'priority' => '', 'total' => 0, 'suggested' => '', 'scored' => false]);

        $priority = '';
        try {
            $q = db()->prepare('SELECT priority FROM crm_candidates WHERE email = ? ORDER BY id DESC LIMIT 1');
            $q->execute([$email]);
            $priority = (string) ($q->fetchColumn() ?: '');
        } catch (Throwable $e) { /* colonne absente : pas de classement connu */ }

        // Réponses stockées, regroupées par formulaire — même table que
        // /forms/answers, mais on garde l'id du champ pour retrouver ses points.
        $rows = [];
        try {
            $st = db()->prepare(
                'SELECT form_id, field_id, value, submitted_at FROM crm_form_answers WHERE email = ? ORDER BY form_id, field_id'
            );
            $st->execute([$email]);
            $rows = $st->fetchAll();
        } catch (Throwable $e) { /* aucune réponse : la liste reste vide */ }

        $byForm = [];
        foreach ($rows as $r) {
            $fid = (int) $r['form_id'];
            $byForm[$fid]['values'][(int) $r['field_id']] = (string) ($r['value'] ?? '');
            $at = (string) $r['submitted_at'];
            if (!isset($byForm[$fid]['at']) || $at > $byForm[$fid]['at']) $byForm[$fid]['at'] = $at;
        }

        $out = [];
        $total = 0;
        $max = 0;
        $scored = false;
        foreach (forms_all(true) as $def) {
            $fid = (int) $def['id'];
            if (!isset($byForm[$fid])) continue;
            $l = form_score_lines($def, $byForm[$fid]['values']);
            if (!$l['detail']) continue;      // formulaire répondu mais non pondéré
            $scored = true;
            $total += (int) $l['score'];
            $max += (int) $l['max'];
            $out[] = [
                'formId' => $fid, 'formName' => (string) $def['name'],
                'submittedAt' => (string) ($byForm[$fid]['at'] ?? ''),
                'score' => (int) $l['score'], 'max' => (int) $l['max'],
                'tier' => form_score_tier((int) $l['score']), 'lines' => $l['detail'],
            ];
        }
        out([
            'forms' => $out, 'tiers' => $tiers, 'priority' => $priority,
            'total' => $total, 'max' => $max, 'scored' => $scored,
            'suggested' => $scored ? form_score_tier($total) : '',
        ]);
    }

    /* --- Formulaires déjà remplis, tous candidats confondus -------------
     * Alimente les pastilles du Suivi candidats : une paire (email, formulaire)
     * par premier envoi. Léger : deux colonnes, une ligne par couple. */
    if ($method === 'GET' && $path === '/forms/answered') {
        try {
            // `at` (dernière réponse) et `nom` : le badge « 📝 Nouveau » du
            // Parcours dit qu'un formulaire vient d'être rempli et lequel.
            $rows = db()->query('SELECT a.email, a.form_id, MAX(a.submitted_at) AS at, MAX(f.name) AS nom
                                 FROM crm_form_answers a LEFT JOIN crm_forms f ON f.id = a.form_id
                                 GROUP BY a.email, a.form_id')->fetchAll();
            out(['answered' => array_map(fn ($r) => ['email' => (string) $r['email'], 'formId' => (int) $r['form_id'],
                'at' => (string) ($r['at'] ?? ''), 'nom' => (string) ($r['nom'] ?? '')], $rows)]);
        } catch (Throwable $e) { out(['answered' => []]); }   // table pas encore créée
    }

    /* --- Remplissage d'un questionnaire PAR LE CONSULTANT ----------------
     * Entretien téléphonique : le candidat n'a pas répondu en ligne, le
     * consultant lui pose les questions et saisit les réponses à sa place
     * depuis la modale de validation d'étape. Même table et même encodage
     * que l'espace candidat (choix multiples joints par « · », parcours
     * professionnel limité à 3 expériences), mêmes contrôles « requis » —
     * la réponse vaut donc « répondu » partout (pastilles, blocages, fiche). */
    if ($method === 'POST' && preg_match('#^/forms/(\d+)/fill$#', $path, $mm)) {
        ensure_forms_schema();
        $fid = (int) $mm[1];
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $email = strtolower(trim((string) ($b['email'] ?? '')));
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            out(['error' => 'email_invalid', 'message' => "Renseignez l'e-mail du candidat dans sa fiche avant de remplir le questionnaire."], 422);
        }
        $def = null;
        foreach (forms_all(true) as $f) if ($f['id'] === $fid) { $def = $f; break; }
        if (!$def) out(['error' => 'not_found'], 404);
        $in = (isset($b['answers']) && is_array($b['answers'])) ? $b['answers'] : [];
        $values = [];
        foreach ($def['fields'] as $f) {
            if (form_est_section($f)) continue;             // un titre n'attend pas de réponse
            $raw = $in[(string) $f['id']] ?? null;
            $v = is_array($raw) ? implode(' · ', array_map(fn ($x) => trim((string) $x), $raw)) : trim((string) ($raw ?? ''));
            if (($f['ftype'] ?? '') === 'experience' && $v !== '') {
                $v = implode("\n", array_slice(preg_split('/\r?\n/', $v) ?: [], 0, 3));
            }
            if (($f['ftype'] ?? '') === 'dispo') $v = form_dispo_normaliser($v, $f['options'] ?? []);
            if (($f['ftype'] ?? '') === 'photo') $v = form_photo_reponse(db(), $v, $email, 'crm', (string) (crm_current_user()['name'] ?? 'Consultant'));
            if (!empty($f['required']) && $v === '') {
                out(['error' => 'incomplete', 'message' => 'La question « ' . $f['label'] . ' » est obligatoire.'], 422);
            }
            $values[(int) $f['id']] = mb_substr($v, 0, 4000);
        }
        db()->exec(
            'CREATE TABLE IF NOT EXISTS crm_form_answers (
               id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
               form_id      INT UNSIGNED NOT NULL,
               field_id     INT UNSIGNED NOT NULL,
               email        VARCHAR(190) NOT NULL,
               value        TEXT         NULL,
               submitted_at DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
               UNIQUE KEY uq_answer (form_id, field_id, email),
               KEY idx_answers_email (email)
             ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare(
                'INSERT INTO crm_form_answers (form_id, field_id, email, value, submitted_at) VALUES (?,?,?,?,NOW())
                 ON DUPLICATE KEY UPDATE value = VALUES(value), submitted_at = VALUES(submitted_at)'
            );
            foreach ($values as $fieldId => $v) $st->execute([$fid, $fieldId, $email, $v]);
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            out(['error' => 'save_failed'], 500);
        }
        $u = crm_current_user();
        audit_log('form_filled_by_consultant', 'form', (string) $def['name'], ['email' => $email, 'saisiPar' => (string) ($u['name'] ?? '')]);
        // Un questionnaire pondéré vaut son score qu'il soit rempli par le
        // candidat en ligne ou dicté au téléphone : même appel, même règle.
        $r = form_score_apply($def, $values, $email, '', 'Saisie par ' . ((string) ($u['name'] ?? '') ?: 'le consultant'));
        out(['ok' => true, 'score' => $r['score'], 'tier' => $r['tier'], 'applied' => $r['applied']]);
    }

    /* --- Vidéothèque de l'espace candidat --------------------------------- */
    if ($method === 'GET' && $path === '/portal-videos') {
        ensure_portal_videos_schema();
        try {
            $rows = db()->query('SELECT * FROM cd_videos ORDER BY position, id')->fetchAll();
            out(['videos' => array_map('portal_video_row', $rows)]);
        } catch (Throwable $e) { out(['videos' => []]); }
    }
    if ($method === 'POST' && $path === '/portal-videos') {
        ensure_portal_videos_schema();
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $title = mb_substr(trim((string) ($b['title'] ?? '')), 0, 140);
        if ($title === '') out(['error' => 'title_required'], 422);
        $pos = (int) db()->query('SELECT COALESCE(MAX(position),0)+1 FROM cd_videos')->fetchColumn();
        db()->prepare('INSERT INTO cd_videos (position, title, duration, thumb, requires_n2, video_url) VALUES (?,?,?,?,?,?)')
            ->execute([
                $pos, $title,
                mb_substr(trim((string) ($b['duration'] ?? '')), 0, 12) ?: '—',
                'clip1.svg',                                          // vignette générique
                !empty($b['requiresN2']) ? 1 : 0,
                trim((string) ($b['url'] ?? '')) !== '' ? mb_substr(trim((string) $b['url']), 0, 500) : null,
            ]);
        audit_log('portal_video_added', 'video', $title);
        $r = db()->query('SELECT * FROM cd_videos WHERE id = ' . (int) db()->lastInsertId())->fetch();
        out(['video' => portal_video_row($r)]);
    }
    if ($method === 'PUT' && preg_match('#^/portal-videos/(\d+)$#', $path, $vm)) {
        ensure_portal_videos_schema();
        $vid = (int) $vm[1];
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $cur = db()->query('SELECT * FROM cd_videos WHERE id = ' . $vid)->fetch();
        if (!$cur) out(['error' => 'not_found'], 404);
        // Déplacement : échange de position avec la voisine.
        if (($b['move'] ?? '') === 'up' || ($b['move'] ?? '') === 'down') {
            $dir = $b['move'] === 'up' ? '<' : '>';
            $ord = $b['move'] === 'up' ? 'DESC' : 'ASC';
            $st = db()->prepare("SELECT id, position FROM cd_videos WHERE position $dir ? ORDER BY position $ord LIMIT 1");
            $st->execute([(int) $cur['position']]);
            if ($n = $st->fetch()) {
                db()->prepare('UPDATE cd_videos SET position = ? WHERE id = ?')->execute([(int) $n['position'], $vid]);
                db()->prepare('UPDATE cd_videos SET position = ? WHERE id = ?')->execute([(int) $cur['position'], (int) $n['id']]);
            }
        } else {
            $title = array_key_exists('title', $b) ? mb_substr(trim((string) $b['title']), 0, 140) : (string) $cur['title'];
            if ($title === '') out(['error' => 'title_required'], 422);
            db()->prepare('UPDATE cd_videos SET title = ?, duration = ?, requires_n2 = ?, video_url = ? WHERE id = ?')
                ->execute([
                    $title,
                    array_key_exists('duration', $b) ? (mb_substr(trim((string) $b['duration']), 0, 12) ?: '—') : (string) $cur['duration'],
                    array_key_exists('requiresN2', $b) ? (!empty($b['requiresN2']) ? 1 : 0) : (int) $cur['requires_n2'],
                    array_key_exists('url', $b) ? (trim((string) $b['url']) !== '' ? mb_substr(trim((string) $b['url']), 0, 500) : null) : ($cur['video_url'] ?? null),
                    $vid,
                ]);
            audit_log('portal_video_updated', 'video', $title);
        }
        $r = db()->query('SELECT * FROM cd_videos WHERE id = ' . $vid)->fetch();
        out(['video' => portal_video_row($r)]);
    }
    if ($method === 'DELETE' && preg_match('#^/portal-videos/(\d+)$#', $path, $vm)) {
        ensure_portal_videos_schema();
        $vid = (int) $vm[1];
        $cur = db()->query('SELECT title FROM cd_videos WHERE id = ' . $vid)->fetch();
        if (!$cur) out(['error' => 'not_found'], 404);
        try { db()->prepare('DELETE FROM cd_video_progress WHERE video_id = ?')->execute([$vid]); } catch (Throwable $e) { /* fk cascade */ }
        db()->prepare('DELETE FROM cd_videos WHERE id = ?')->execute([$vid]);
        audit_log('portal_video_deleted', 'video', (string) $cur['title']);
        out(['ok' => true]);
    }

    /* --- « Mes documents » de l'espace candidat (cd_documents) --- */
    if ($method === 'GET' && $path === '/portal-docs') {
        ensure_portal_docs_schema();
        try {
            $rows = db()->query('SELECT * FROM cd_documents ORDER BY position, id')->fetchAll();
            out(['docs' => array_map('portal_doc_row', $rows)]);
        } catch (Throwable $e) { out(['docs' => []]); }
    }
    if ($method === 'POST' && $path === '/portal-docs') {
        ensure_portal_docs_schema();
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $title = mb_substr(trim((string) ($b['title'] ?? '')), 0, 160);
        if ($title === '') out(['error' => 'title_required'], 422);
        $pos = (int) db()->query('SELECT COALESCE(MAX(position),0)+1 FROM cd_documents')->fetchColumn();
        db()->prepare('INSERT INTO cd_documents (position, title, meta, status, icon, requires_n2, legal_note) VALUES (?,?,?,?,?,?,?)')
            ->execute([
                $pos, $title,
                mb_substr(trim((string) ($b['meta'] ?? '')), 0, 160),
                'a_lire', 'file',
                !empty($b['requiresN2']) ? 1 : 0,
                trim((string) ($b['legalNote'] ?? '')) !== '' ? mb_substr(trim((string) $b['legalNote']), 0, 255) : null,
            ]);
        audit_log('portal_doc_added', 'document', $title);
        $r = db()->query('SELECT * FROM cd_documents WHERE id = ' . (int) db()->lastInsertId())->fetch();
        out(['doc' => portal_doc_row($r)]);
    }
    if ($method === 'PUT' && preg_match('#^/portal-docs/(\d+)$#', $path, $dm)) {
        ensure_portal_docs_schema();
        $did = (int) $dm[1];
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $cur = db()->query('SELECT * FROM cd_documents WHERE id = ' . $did)->fetch();
        if (!$cur) out(['error' => 'not_found'], 404);
        // Déplacement : échange de position avec le voisin.
        if (($b['move'] ?? '') === 'up' || ($b['move'] ?? '') === 'down') {
            $dir = $b['move'] === 'up' ? '<' : '>';
            $ord = $b['move'] === 'up' ? 'DESC' : 'ASC';
            $st = db()->prepare("SELECT id, position FROM cd_documents WHERE position $dir ? ORDER BY position $ord LIMIT 1");
            $st->execute([(int) $cur['position']]);
            if ($n = $st->fetch()) {
                db()->prepare('UPDATE cd_documents SET position = ? WHERE id = ?')->execute([(int) $n['position'], $did]);
                db()->prepare('UPDATE cd_documents SET position = ? WHERE id = ?')->execute([(int) $cur['position'], (int) $n['id']]);
            }
        } else {
            $title = array_key_exists('title', $b) ? mb_substr(trim((string) $b['title']), 0, 160) : (string) $cur['title'];
            if ($title === '') out(['error' => 'title_required'], 422);
            db()->prepare('UPDATE cd_documents SET title = ?, meta = ?, requires_n2 = ?, legal_note = ? WHERE id = ?')
                ->execute([
                    $title,
                    array_key_exists('meta', $b) ? mb_substr(trim((string) $b['meta']), 0, 160) : (string) $cur['meta'],
                    array_key_exists('requiresN2', $b) ? (!empty($b['requiresN2']) ? 1 : 0) : (int) $cur['requires_n2'],
                    array_key_exists('legalNote', $b) ? (trim((string) $b['legalNote']) !== '' ? mb_substr(trim((string) $b['legalNote']), 0, 255) : null) : ($cur['legal_note'] ?? null),
                    $did,
                ]);
            audit_log('portal_doc_updated', 'document', $title);
        }
        $r = db()->query('SELECT * FROM cd_documents WHERE id = ' . $did)->fetch();
        out(['doc' => portal_doc_row($r)]);
    }
    if ($method === 'DELETE' && preg_match('#^/portal-docs/(\d+)$#', $path, $dm)) {
        ensure_portal_docs_schema();
        $did = (int) $dm[1];
        $cur = db()->query('SELECT title FROM cd_documents WHERE id = ' . $did)->fetch();
        if (!$cur) out(['error' => 'not_found'], 404);
        db()->prepare('DELETE FROM cd_documents WHERE id = ?')->execute([$did]);
        audit_log('portal_doc_deleted', 'document', (string) $cur['title']);
        out(['ok' => true]);
    }

    /* --- Micro-modules attachés aux étapes (#5) --- */
    if ($method === 'GET' && $path === '/stage-modules') {
        ensure_stage_modules_schema();
        $rows = db()->query('SELECT * FROM crm_stage_modules ORDER BY stage_idx, position, id')->fetchAll();
        out(['modules' => array_map('stage_module_row', $rows)]);
    }
    if ($method === 'POST' && $path === '/stage-modules') {
        ensure_stage_modules_schema();
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $key = (string) ($b['moduleKey'] ?? '');
        if (!in_array($key, STAGE_MODULE_KEYS, true)) out(['error' => 'module_key_invalid'], 422);
        $title = mb_substr(trim((string) ($b['title'] ?? '')), 0, 160);
        if ($title === '') out(['error' => 'title_required'], 422);
        $stageIdx = max(0, (int) ($b['stageIdx'] ?? 0));
        $u = crm_current_user();
        $pos = (int) db()->query('SELECT COALESCE(MAX(position),0)+1 FROM crm_stage_modules WHERE stage_idx = ' . $stageIdx)->fetchColumn();
        db()->prepare('INSERT INTO crm_stage_modules (stage_idx,position,module_key,title,subtitle,config,required,enabled,created_by) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute([
                $stageIdx, $pos, $key, $title,
                mb_substr(trim((string) ($b['subtitle'] ?? '')), 0, 255),
                isset($b['config']) && is_array($b['config']) ? json_encode($b['config'], JSON_UNESCAPED_UNICODE) : null,
                !empty($b['required']) ? 1 : 0,
                array_key_exists('enabled', $b) && empty($b['enabled']) ? 0 : 1,
                mb_substr((string) ($u['name'] ?? ''), 0, 160),
            ]);
        $id = (int) db()->lastInsertId();
        audit_log('stage_module_added', 'stage_module', $title, ['stageIdx' => $stageIdx, 'moduleKey' => $key]);
        out(['module' => stage_module_row(db()->query('SELECT * FROM crm_stage_modules WHERE id = ' . $id)->fetch())]);
    }
    if ($method === 'PUT' && preg_match('#^/stage-modules/(\d+)$#', $path, $mm)) {
        ensure_stage_modules_schema();
        $mid = (int) $mm[1];
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $cur = db()->query('SELECT * FROM crm_stage_modules WHERE id = ' . $mid)->fetch();
        if (!$cur) out(['error' => 'not_found'], 404);
        $key = array_key_exists('moduleKey', $b) ? (string) $b['moduleKey'] : (string) $cur['module_key'];
        if (!in_array($key, STAGE_MODULE_KEYS, true)) out(['error' => 'module_key_invalid'], 422);
        $title = array_key_exists('title', $b) ? mb_substr(trim((string) $b['title']), 0, 160) : (string) $cur['title'];
        if ($title === '') out(['error' => 'title_required'], 422);
        db()->prepare('UPDATE crm_stage_modules SET stage_idx=?, module_key=?, title=?, subtitle=?, config=?, required=?, enabled=? WHERE id=?')
            ->execute([
                array_key_exists('stageIdx', $b) ? max(0, (int) $b['stageIdx']) : (int) $cur['stage_idx'],
                $key, $title,
                array_key_exists('subtitle', $b) ? mb_substr(trim((string) $b['subtitle']), 0, 255) : (string) ($cur['subtitle'] ?? ''),
                array_key_exists('config', $b) ? (is_array($b['config']) ? json_encode($b['config'], JSON_UNESCAPED_UNICODE) : null) : $cur['config'],
                array_key_exists('required', $b) ? (!empty($b['required']) ? 1 : 0) : (int) $cur['required'],
                array_key_exists('enabled', $b) ? (!empty($b['enabled']) ? 1 : 0) : (int) $cur['enabled'],
                $mid,
            ]);
        audit_log('stage_module_updated', 'stage_module', $title, ['id' => $mid]);
        out(['module' => stage_module_row(db()->query('SELECT * FROM crm_stage_modules WHERE id = ' . $mid)->fetch())]);
    }
    if ($method === 'DELETE' && preg_match('#^/stage-modules/(\d+)$#', $path, $mm)) {
        ensure_stage_modules_schema();
        $mid = (int) $mm[1];
        $cur = db()->query('SELECT title FROM crm_stage_modules WHERE id = ' . $mid)->fetch();
        db()->prepare('DELETE FROM crm_stage_modules WHERE id = ?')->execute([$mid]);
        audit_log('stage_module_removed', 'stage_module', (string) ($cur['title'] ?? ''), ['id' => $mid]);
        out(['ok' => true]);
    }

    /* --- Consultants (crm_users) + Journal d'activité (crm_audit_log) — admin --- */
    if ($method === 'GET' && $path === '/users') {
        require_crm_admin();
        $rows = db()->query('SELECT id, email, name, role, active, created_at, last_login_at FROM crm_users ORDER BY active DESC, name')->fetchAll();
        out(['users' => array_map('crm_user_row', $rows)]);
    }
    if ($method === 'POST' && $path === '/users') {
        require_crm_admin();
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $email = strtolower(trim((string) ($b['email'] ?? '')));
        $name  = mb_substr(trim((string) ($b['name'] ?? '')), 0, 160);
        $role  = ($b['role'] ?? '') === 'admin' ? 'admin' : 'consultant';
        $pw    = (string) ($b['password'] ?? '');
        if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) out(['error' => 'email_invalid'], 422);
        if ($name === '') out(['error' => 'name_required'], 422);
        if (strlen($pw) < 10) out(['error' => 'weak_password'], 422);
        if (crm_find_user($email)) out(['error' => 'email_exists'], 409);
        db()->prepare('INSERT INTO crm_users (email, password_hash, name, role, active) VALUES (?,?,?,?,1)')
            ->execute([$email, password_hash($pw, PASSWORD_BCRYPT), $name, $role]);
        $id = (int) db()->lastInsertId();
        audit_log('user_created', 'user', $email, ['role' => $role, 'name' => $name]);
        $row = db()->query('SELECT id, email, name, role, active, created_at, last_login_at FROM crm_users WHERE id = ' . $id)->fetch();
        out(['user' => crm_user_row($row)]);
    }
    if ($method === 'PUT' && preg_match('#^/users/(\d+)$#', $path, $mm)) {
        require_crm_admin();
        $uid = (int) $mm[1];
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $cur = db()->query('SELECT id, email, name, role, active FROM crm_users WHERE id = ' . $uid)->fetch();
        if (!$cur) out(['error' => 'not_found'], 404);
        $me = crm_current_user();
        $name = array_key_exists('name', $b) ? mb_substr(trim((string) $b['name']), 0, 160) : (string) $cur['name'];
        $role = array_key_exists('role', $b) ? (($b['role'] === 'admin') ? 'admin' : 'consultant') : (string) $cur['role'];
        $active = array_key_exists('active', $b) ? (!empty($b['active']) ? 1 : 0) : (int) $cur['active'];
        // Garde-fou : un admin ne peut ni se rétrograder ni se désactiver lui-même
        // (évite de se verrouiller hors de l'administration).
        if ($me && (int) $me['id'] === $uid) { $role = 'admin'; $active = 1; }
        if ($name === '') out(['error' => 'name_required'], 422);
        db()->prepare('UPDATE crm_users SET name=?, role=?, active=? WHERE id=?')->execute([$name, $role, $active, $uid]);
        if (isset($b['password']) && (string) $b['password'] !== '') {
            if (strlen((string) $b['password']) < 10) out(['error' => 'weak_password'], 422);
            db()->prepare('UPDATE crm_users SET password_hash=? WHERE id=?')->execute([password_hash((string) $b['password'], PASSWORD_BCRYPT), $uid]);
        }
        audit_log('user_updated', 'user', (string) $cur['email'], ['role' => $role, 'active' => (bool) $active, 'pwChanged' => isset($b['password']) && (string) $b['password'] !== '']);
        $row = db()->query('SELECT id, email, name, role, active, created_at, last_login_at FROM crm_users WHERE id = ' . $uid)->fetch();
        out(['user' => crm_user_row($row)]);
    }
    if ($method === 'GET' && $path === '/audit') {
        ensure_audit_schema();
        $cand = trim((string) ($_GET['candidate'] ?? ''));
        // Le journal COMPLET reste réservé aux administrateurs : il traverse
        // tous les dossiers et toutes les personnes. Celui d'UN candidat est
        // ouvert à l'équipe — c'est l'historique du dossier qu'elle suit, et le
        // lui cacher obligerait à demander à un admin ce qui s'est passé hier.
        if ($cand === '') require_crm_admin();
        $limit = max(1, min(500, (int) ($_GET['limit'] ?? 200)));
        $cond = [];
        $params = [];
        if (isset($_GET['user']) && $_GET['user'] !== '') { $cond[] = 'user_id = ?'; $params[] = (int) $_GET['user']; }
        if ($cand !== '') {
            // Les actions d'un candidat le désignent tantôt par son nom, tantôt
            // par son e-mail (le questionnaire ne connaît que l'adresse).
            $email = '';
            try {
                $q = db()->prepare('SELECT email FROM crm_candidates WHERE name = ? LIMIT 1');
                $q->execute([$cand]);
                $email = strtolower(trim((string) ($q->fetchColumn() ?: '')));
            } catch (Throwable $e) { /* fiche introuvable : le nom suffira */ }
            if ($email !== '') { $cond[] = '(entity_ref = ? OR LOWER(entity_ref) = ?)'; $params[] = $cand; $params[] = $email; }
            else { $cond[] = 'entity_ref = ?'; $params[] = $cand; }
        }
        $where = $cond ? 'WHERE ' . implode(' AND ', $cond) : '';
        $st = db()->prepare("SELECT id, user_id, user_name, user_email, session_id, action, entity_type, entity_ref, detail, ip, created_at FROM crm_audit_log $where ORDER BY id DESC LIMIT $limit");
        $st->execute($params);
        $rows = array_map(fn ($r) => [
            'id' => (int) $r['id'], 'userId' => $r['user_id'] !== null ? (int) $r['user_id'] : null,
            'userName' => (string) $r['user_name'], 'userEmail' => (string) $r['user_email'],
            'session' => (string) $r['session_id'], 'action' => (string) $r['action'],
            'entityType' => (string) $r['entity_type'], 'entityRef' => (string) $r['entity_ref'],
            'detail' => $r['detail'] !== null ? (string) $r['detail'] : '', 'ip' => (string) ($r['ip'] ?? ''),
            'createdAt' => (string) $r['created_at'],
        ], $st->fetchAll());
        out(['audit' => $rows]);
    }

    /* --- Campagnes marketing (crm_campaigns) --- */
    if ($method === 'GET' && $path === '/campaigns') {
        ensure_crm_marketing_schema();
        $rows = db()->query('SELECT * FROM crm_campaigns WHERE archived = 0 ORDER BY position, id')->fetchAll();
        out(['campaigns' => array_map('campaign_row', $rows)]);
    }
    if ($method === 'POST' && $path === '/campaigns') {
        ensure_crm_marketing_schema();
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $name = mb_substr(trim((string) ($b['name'] ?? '')), 0, 160);
        if ($name === '') out(['error' => 'name_required'], 422);
        ['meta' => $meta, 'absorb' => $absorb] = campaign_meta_from_body($b, 0);
        $u = crm_current_user();
        $pos = (int) db()->query('SELECT COALESCE(MAX(position),0)+1 FROM crm_campaigns')->fetchColumn();
        $st = db()->prepare('INSERT INTO crm_campaigns (position,name,ctype,platform,start_date,end_date,spend,emplacement_id,created_by,meta_campaign_id) VALUES (?,?,?,?,?,?,?,?,?,?)');
        $st->execute([
            $pos, $name,
            mb_substr(trim((string) ($b['ctype'] ?? '')), 0, 80),
            mb_substr(trim((string) ($b['platform'] ?? '')), 0, 80),
            crm_date_or_null($b['startDate'] ?? null),
            crm_date_or_null($b['endDate'] ?? null),
            max(0, (float) ($b['spend'] ?? 0)),
            campaign_emplacement_or_null($b['emplacementId'] ?? null),
            mb_substr((string) ($u['name'] ?? ''), 0, 160),
            null,
        ]);
        $id = (int) db()->lastInsertId();
        // Reprise d'abord, ID ensuite : il ne vit jamais sur deux campagnes actives.
        $repris = $absorb ? campaign_absorb($id, $absorb) : [];
        if ($meta !== false && $meta !== null) db()->prepare('UPDATE crm_campaigns SET meta_campaign_id = ? WHERE id = ?')->execute([$meta, $id]);
        campaign_set_emplacements($id, is_array($b['emplacementIds'] ?? null) ? $b['emplacementIds'] : (isset($b['emplacementId']) ? [$b['emplacementId']] : []));
        // Une campagne neuve n'a de leads que ceux qu'elle reprend.
        $routage = campaign_route_after_save($id, [], $repris);
        $row = db()->query('SELECT * FROM crm_campaigns WHERE id = ' . $id)->fetch();
        out(['campaign' => campaign_row($row), 'rattaches' => $routage['rattaches'], 'laisses' => $routage['laisses'], 'rattacheA' => $routage['emplacement'], 'repris' => count($repris), 'absorbed' => $absorb ?: null]);
    }
    if ($method === 'PUT' && preg_match('#^/campaigns/(\d+)$#', $path, $m)) {
        ensure_crm_marketing_schema();
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $name = mb_substr(trim((string) ($b['name'] ?? '')), 0, 160);
        if ($name === '') out(['error' => 'name_required'], 422);
        $id = (int) $m[1];
        if (!db()->query('SELECT id FROM crm_campaigns WHERE id = ' . $id)->fetchColumn()) out(['error' => 'not_found'], 404);
        ['meta' => $meta, 'absorb' => $absorb] = campaign_meta_from_body($b, $id);
        $avant = campaign_active_emplacement_ids($id);
        $st = db()->prepare('UPDATE crm_campaigns SET name=?,ctype=?,platform=?,start_date=?,end_date=?,spend=?,emplacement_id=? WHERE id=?');
        $st->execute([
            $name,
            mb_substr(trim((string) ($b['ctype'] ?? '')), 0, 80),
            mb_substr(trim((string) ($b['platform'] ?? '')), 0, 80),
            crm_date_or_null($b['startDate'] ?? null),
            crm_date_or_null($b['endDate'] ?? null),
            max(0, (float) ($b['spend'] ?? 0)),
            campaign_emplacement_or_null($b['emplacementId'] ?? null),
            $id,
        ]);
        // Reprise d'abord, ID ensuite : il ne vit jamais sur deux campagnes actives.
        $repris = $absorb ? campaign_absorb($id, $absorb) : [];
        // Clé absente = ID conservé (un écran qui ne connaît pas le champ n'efface rien).
        if ($meta !== false) db()->prepare('UPDATE crm_campaigns SET meta_campaign_id = ? WHERE id = ?')->execute([$meta, $id]);
        campaign_set_emplacements($id, is_array($b['emplacementIds'] ?? null) ? $b['emplacementIds'] : (isset($b['emplacementId']) ? [$b['emplacementId']] : []));
        $routage = campaign_route_after_save($id, $avant, $repris);
        $row = db()->query('SELECT * FROM crm_campaigns WHERE id = ' . $id)->fetch();
        if (!$row) out(['error' => 'not_found'], 404);
        out(['campaign' => campaign_row($row), 'rattaches' => $routage['rattaches'], 'laisses' => $routage['laisses'], 'rattacheA' => $routage['emplacement'], 'repris' => count($repris), 'absorbed' => $absorb ?: null]);
    }
    if ($method === 'DELETE' && preg_match('#^/campaigns/(\d+)$#', $path, $m)) {
        ensure_crm_marketing_schema();
        // On détache les candidats liés puis on archive (préserve l'historique).
        db()->prepare('UPDATE crm_candidates SET campaign_id = NULL WHERE campaign_id = ?')->execute([(int) $m[1]]);
        db()->prepare('UPDATE crm_campaigns SET archived = 1 WHERE id = ?')->execute([(int) $m[1]]);
        // campaign_id vit dans une table /state : les onglets ouverts doivent
        // recharger, sinon leur prochain enregistrement ressuscite le lien.
        crm_bump_state_rev();
        out(['ok' => true]);
    }

    /* --- Analyse de localisation d'une campagne : magasin + candidats
     * géocodés, distances (Haversine), provinces. Le géocodage neuf est
     * budgété (Nominatim : 1 req/s) : `pending` > 0 → le front rappelle
     * l'endpoint jusqu'à cache complet. --- */
    if ($method === 'GET' && preg_match('#^/geo/campaign/(\d+)$#', $path, $gm)) {
        ensure_crm_marketing_schema();
        geo_ensure_cache();
        $cid = (int) $gm[1];
        $k = db()->query('SELECT * FROM crm_campaigns WHERE id = ' . $cid)->fetch();
        if (!$k) out(['error' => 'not_found'], 404);
        $LIVE_BUDGET = 12;                       // max ~13 s de géocodage par appel
        $liveUsed = 0; $pending = 0;

        // Magasins = les emplacements rattachés à la campagne (un ou plusieurs).
        $stores = [];
        foreach (campaign_emplacement_ids($cid) as $eid) {
            $o = db()->query('SELECT * FROM cd_opportunities WHERE id = ' . (int) $eid)->fetch();
            if (!$o) continue;
            $zip = (string) ($o['postal_code'] ?? '');
            $lat = isset($o['lat']) && $o['lat'] !== null ? (float) $o['lat'] : null;
            $lng = isset($o['lng']) && $o['lng'] !== null ? (float) $o['lng'] : null;
            if ($lat === null || $lng === null) {
                $q = trim(implode(', ', array_filter([(string) $o['spot'], trim($zip . ' ' . (string) $o['city'])])) . ', Belgique');
                $wasLive = false;
                $pos = geo_lookup($q, $liveUsed < $LIVE_BUDGET, $wasLive);
                if ($wasLive) $liveUsed++;
                if ($pos) { $lat = $pos['lat']; $lng = $pos['lng']; }
                elseif ($liveUsed >= $LIVE_BUDGET) $pending++;
            }
            $stores[] = [
                'id' => (int) $o['id'],
                'name' => trim((string) $o['city'] . ((string) $o['spot'] !== '' ? ' — ' . $o['spot'] : '')),
                'city' => (string) $o['city'], 'address' => (string) $o['spot'],
                'zip' => $zip, 'province' => $zip !== '' ? be_province($zip) : '',
                'lat' => $lat, 'lng' => $lng,
            ];
        }
        $store = $stores[0] ?? null;             // compat : premier magasin

        // Étapes + micro-modules « questionnaire » : pour le badge « étape x/y »
        // et le badge oui/non « modules demandés faits » de chaque candidat.
        $stageCount = 0; $qModules = []; $answered = [];
        try { $stageCount = (int) db()->query('SELECT COUNT(*) FROM crm_stages')->fetchColumn(); } catch (Throwable $e) {}
        try {
            foreach (db()->query("SELECT stage_idx, config FROM crm_stage_modules WHERE module_key = 'questionnaire' AND enabled = 1")->fetchAll() as $qm) {
                $cfg = json_decode((string) ($qm['config'] ?? ''), true);
                $fid = is_array($cfg) ? (int) ($cfg['formId'] ?? 0) : 0;
                if ($fid > 0) $qModules[] = ['stageIdx' => (int) $qm['stage_idx'], 'formId' => $fid];
            }
            foreach (db()->query('SELECT DISTINCT form_id, email FROM crm_form_answers')->fetchAll() as $a) {
                $answered[(int) $a['form_id'] . '|' . strtolower(trim((string) $a['email']))] = true;
            }
        } catch (Throwable $e) { /* tables absentes : badges neutres */ }

        // Candidats de la campagne — géocodés par code postal (précision commune).
        $st = db()->prepare('SELECT name, email, zone, postal_code, stage_idx, closed, closure_reason, created_at FROM crm_candidates WHERE campaign_id = ? ORDER BY name');
        $st->execute([$cid]);
        $cands = [];
        foreach ($st->fetchAll() as $r) {
            $zip = trim((string) ($r['postal_code'] ?? ''));
            $lat = null; $lng = null; $geocodable = $zip !== '';
            if ($geocodable) {
                $wasLive = false;
                $pos = geo_lookup($zip . ', Belgique', $liveUsed < $LIVE_BUDGET, $wasLive);
                if ($wasLive) $liveUsed++;
                if ($pos) { $lat = $pos['lat']; $lng = $pos['lng']; }
                elseif ($liveUsed >= $LIVE_BUDGET && $pos === null) {
                    // Peut-être simplement pas encore géocodé (budget épuisé).
                    $stc = db()->prepare('SELECT id FROM crm_geo_cache WHERE query = ?');
                    $stc->execute([mb_substr($zip . ', Belgique', 0, 190)]);
                    if (!$stc->fetch()) $pending++;
                }
            }
            // Rattachement au magasin : d'abord l'emplacement souhaité du candidat
            // (sa zone correspond à un magasin de la campagne), sinon le magasin
            // géocodé le plus proche. La distance est celle vers SON magasin.
            $norm = function (string $x): string { return mb_strtolower(trim(preg_replace('/\s*[—–-]\s*$/u', '', $x))); };
            $zoneN = $norm((string) ($r['zone'] ?? ''));
            $storeId = null; $dist = null;
            if ($zoneN !== '') {
                foreach ($stores as $sto) {
                    if ($norm($sto['name']) === $zoneN || $norm($sto['city']) === $zoneN) { $storeId = $sto['id']; break; }
                }
            }
            if ($storeId !== null && $lat !== null) {
                foreach ($stores as $sto) {
                    if ($sto['id'] === $storeId && $sto['lat'] !== null) { $dist = round(geo_distance_km((float) $sto['lat'], (float) $sto['lng'], $lat, $lng), 1); }
                }
            }
            if ($storeId === null && $lat !== null) {
                foreach ($stores as $sto) {
                    if ($sto['lat'] === null) continue;
                    $d = round(geo_distance_km((float) $sto['lat'], (float) $sto['lng'], $lat, $lng), 1);
                    if ($dist === null || $d < $dist) { $dist = $d; $storeId = $sto['id']; }
                }
            }
            $closed = (int) ($r['closed'] ?? 0) === 1;
            // Modules demandés jusqu'à l'étape atteinte : combien sont remplis ?
            $sidx = (int) ($r['stage_idx'] ?? 0);
            $email = strtolower(trim((string) ($r['email'] ?? '')));
            $modTotal = 0; $modDone = 0;
            foreach ($qModules as $qm) {
                if ($qm['stageIdx'] > $sidx) continue;
                $modTotal++;
                if ($email !== '' && isset($answered[$qm['formId'] . '|' . $email])) $modDone++;
            }
            $cands[] = [
                'name' => (string) $r['name'], 'zone' => (string) $r['zone'],
                'stageIdx' => $sidx,
                'modules' => $modTotal > 0 ? ['done' => $modDone, 'total' => $modTotal] : null,
                'zip' => $zip, 'province' => $zip !== '' ? be_province($zip) : '',
                'lat' => $lat, 'lng' => $lng, 'distanceKm' => $dist,
                'storeId' => $storeId,
                'status' => $closed ? ((string) ($r['closure_reason'] ?? '') !== '' && preg_match('/abouti|ouverte/i', (string) $r['closure_reason']) ? 'converti' : 'arrêté') : 'actif',
                'createdAt' => (string) ($r['created_at'] ?? ''),
                'geocoded' => $lat !== null,
            ];
        }
        out(['campaign' => campaign_row($k), 'store' => $store, 'stores' => $stores, 'candidates' => $cands, 'stageCount' => $stageCount, 'pending' => $pending]);
    }

    /* --- Candidat saisi manuellement (crm_candidates) --- */
    if ($method === 'POST' && $path === '/candidates') {
        out(create_manual_candidate(json_decode(file_get_contents('php://input') ?: 'null', true)));
    }

    /* Reclasser un candidat DÉJÀ enregistré. Écriture ciblée plutôt que passage
       par /state : le rappel doit être recalculé, et la fiche ouverte ne doit
       pas risquer un 409 en enregistrant tout l'état pour un seul champ. */
    /* --- Contacts / candidats : vérifier (et corriger) la répartition -----
     *
     * Le statut d'une personne a été posé au moment où elle a franchi l'étape
     * de bascule. Déplacer ensuite le drapeau dans Paramètres → Étapes ne
     * reclasse personne : les fiches d'avant restent du côté décidé par
     * l'ANCIEN drapeau, et se retrouvent dans le mauvais écran.
     *
     * GET  : la liste des désaccords, sans rien toucher.
     * POST : on aligne. Les dossiers arrêtés ne bougent pas — leur place dans
     *        les Archives ne dépend pas de ce partage. */
    if (($method === 'GET' || $method === 'POST') && $path === '/candidates/reconcile') {
        ensure_crm_marketing_schema();
        $bidx = crm_bascule_idx();
        $stageName = '';
        try {
            $n = db()->prepare('SELECT name FROM crm_stages WHERE position = ? LIMIT 1');
            $n->execute([$bidx]);
            $stageName = (string) ($n->fetchColumn() ?: '');
        } catch (Throwable $e) { /* nom indisponible : l'index suffit */ }

        $rows = db()->query(
            'SELECT id, name, email, stage_idx, person_status, closed FROM crm_candidates ORDER BY position, id'
        )->fetchAll();
        $ecarts = [];
        $vus = 0;
        foreach ($rows as $r) {
            if ((int) $r['closed'] === 1) continue;
            $vus++;
            $attendu = (int) $r['stage_idx'] > $bidx ? 'candidat' : 'contact';
            $actuel = ((string) ($r['person_status'] ?? 'contact')) === 'candidat' ? 'candidat' : 'contact';
            if ($actuel === $attendu) continue;
            $ecarts[] = [
                'id' => (int) $r['id'], 'name' => (string) $r['name'], 'email' => (string) ($r['email'] ?? ''),
                'stageIdx' => (int) $r['stage_idx'], 'from' => $actuel, 'to' => $attendu,
            ];
        }

        if ($method === 'GET') {
            out(['basculeIdx' => $bidx, 'basculeName' => $stageName, 'checked' => $vus, 'ecarts' => $ecarts]);
        }

        $actor = crm_current_user();
        $qui = mb_substr((string) ($actor['name'] ?? ($actor['email'] ?? '')), 0, 160);
        // Promotion : on date la conversion sans écraser une date déjà connue.
        // Rétrogradation : la date de conversion n'a plus d'objet, elle part.
        $up = db()->prepare(
            "UPDATE crm_candidates
                SET person_status = ?,
                    converted_at = CASE WHEN ? = 'candidat' THEN COALESCE(converted_at, stage_changed_at, created_at, NOW()) ELSE NULL END,
                    converted_by = CASE WHEN ? = 'candidat' THEN (CASE WHEN converted_by = '' THEN ? ELSE converted_by END) ELSE '' END
              WHERE id = ?"
        );
        foreach ($ecarts as $e) $up->execute([$e['to'], $e['to'], $e['to'], $qui, $e['id']]);
        if ($ecarts) crm_bump_state_rev();
        audit_log('persons_reconciled', 'stage', $stageName !== '' ? $stageName : ('position ' . $bidx),
            ['corrigees' => count($ecarts), 'verifiees' => $vus]);
        out(['ok' => true, 'basculeIdx' => $bidx, 'basculeName' => $stageName, 'checked' => $vus, 'ecarts' => $ecarts]);
    }

    /* Reprise emplacement : GET = simulation (rien n'est écrit), POST = on écrit.
     * Toujours consultable avant d'agir — c'est le métier qui décide, pas nous. */
    // Effacement RGPD d'un candidat : GET = simulation, POST = écriture.
    // Administrateur seulement — c'est irréversible.
    if (($method === 'GET' || $method === 'POST') && $path === '/candidates/erase') {
        require_crm_admin();
        ensure_crm_marketing_schema();
        $b = $method === 'POST' ? (json_decode(file_get_contents('php://input') ?: 'null', true) ?: []) : $_GET;
        $r = candidat_effacement((string) ($b['email'] ?? ''), (string) ($b['name'] ?? ''), $method === 'POST');
        $code = $r['ok'] ? 200 : (($r['error'] ?? '') === 'not_found' ? 404 : (($r['error'] ?? '') === 'blocked' ? 409 : 500));
        out($r, $method === 'GET' && ($r['error'] ?? '') === 'blocked' ? 200 : $code);
    }

    if (($method === 'GET' || $method === 'POST') && $path === '/candidates/link-opps') {
        $rap = candidates_link_opps($method === 'POST');
        if ($method === 'POST') {
            if ($rap['lies']) crm_bump_state_rev();
            audit_log('candidates_linked_opps', 'candidate', '',
                ['rattachees' => count($rap['lies']), 'ambigues' => count($rap['ambigus']), 'orphelines' => count($rap['orphelins'])]);
        }
        out(['ok' => true, 'applique' => $method === 'POST'] + $rap);
    }

    if ($method === 'POST' && $path === '/candidates/priority') {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $name = trim((string) ($b['candidate'] ?? ''));
        if ($name === '') out(['error' => 'candidate_required'], 422);
        $prio = in_array($b['priority'] ?? '', ['A', 'B', 'C', 'D'], true) ? (string) $b['priority'] : '';
        ensure_crm_marketing_schema();
        ensure_reminders_schema();
        $st = db()->prepare('UPDATE crm_candidates SET priority = ? WHERE name = ?');
        $st->execute([$prio, $name]);
        if ($st->rowCount() === 0 && !db()->query('SELECT 1 FROM crm_candidates WHERE name = ' . db()->quote($name))->fetchColumn()) {
            out(['error' => 'not_found'], 404);
        }
        $u = crm_current_user();
        // Le rappel de premier contact suit la nouvelle priorité : l'ancien est
        // annulé (jamais supprimé — il reste au journal), un neuf est daté.
        db()->prepare("UPDATE crm_reminders SET status = 'annule', done_at = NOW(), done_by = ?
                        WHERE candidate = ? AND status = 'ouvert' AND reason = 'Premier contact'")
            ->execute([mb_substr((string) ($u['name'] ?? ''), 0, 160), $name]);
        if ($prio !== '') reminder_create($name, $prio, 'Premier contact');
        crm_bump_state_rev();
        audit_log('candidate_priority', 'candidate', $name, ['priority' => $prio]);
        reminders_gcal_sync();
        out(['ok' => true, 'rev' => (int) (setting('state_rev') ?? 0), 'reminders' => reminders_open()]);
    }

    /* --- priorités A/B/C/D + rappels internes (aucun envoi au candidat) --- */
    /* --- Créneaux de rendez-vous proposés au candidat -------------------- */
    if ($method === 'GET' && $path === '/agenda-slots') {
        ensure_slots_schema();
        try {
            // Les créneaux passés n'intéressent plus personne, sauf s'ils sont
            // pris : on garde ceux-là pour que la fiche reste lisible.
            $rows = db()->query(
                'SELECT * FROM cd_agenda_slots
                  WHERE starts_at IS NULL OR starts_at > (NOW() - INTERVAL 1 DAY) OR is_booked = 1
                  ORDER BY starts_at IS NULL, starts_at, day_order, time_label'
            )->fetchAll();
            out(['slots' => array_map('slot_row', $rows)]);
        } catch (Throwable $e) { out(['slots' => []]); }
    }
    if ($method === 'POST' && $path === '/agenda-slots') {
        ensure_slots_schema();
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        // Générateur : une plage de dates × des heures, en sautant les jours
        // non cochés. Ouvrir un mois de créneaux à la main est une corvée que
        // personne ne fera — et sans créneaux, le questionnaire ne propose rien.
        $from = trim((string) ($b['from'] ?? ''));
        $to   = trim((string) ($b['to'] ?? '')) ?: $from;
        $hours = is_array($b['hours'] ?? null) ? $b['hours'] : [];
        $days  = is_array($b['days'] ?? null) ? array_map('intval', $b['days']) : [1, 2, 3, 4, 5];
        $dur   = max(15, min(240, (int) ($b['durationMin'] ?? 45)));
        $loc   = mb_substr(trim((string) ($b['location'] ?? '')), 0, 190);
        $t0 = strtotime($from); $t1 = strtotime($to);
        if ($t0 === false || $t1 === false || !$hours) out(['error' => 'bad_range', 'message' => 'Indiquez une période et au moins une heure.'], 422);
        if ($t1 < $t0) out(['error' => 'bad_range', 'message' => 'La date de fin précède la date de début.'], 422);
        if (($t1 - $t0) > 370 * 86400) out(['error' => 'bad_range', 'message' => 'Période trop longue (un an au maximum).'], 422);

        $ins = db()->prepare(
            'INSERT INTO cd_agenda_slots (day_label, time_label, day_order, is_booked, starts_at, duration_min, location, active)
             VALUES (?,?,?,0,?,?,?,1)'
        );
        $seen = db()->prepare('SELECT id FROM cd_agenda_slots WHERE starts_at = ? LIMIT 1');
        $made = 0; $skipped = 0; $order = 0;
        for ($d = $t0; $d <= $t1; $d += 86400) {
            if (!in_array((int) date('N', $d), $days, true)) continue;
            $order++;
            foreach ($hours as $h) {
                if (!preg_match('/^(\d{1,2}):(\d{2})$/', trim((string) $h), $hm)) continue;
                $starts = date('Y-m-d', $d) . ' ' . str_pad($hm[1], 2, '0', STR_PAD_LEFT) . ':' . $hm[2] . ':00';
                // Deux créneaux à la même minute seraient deux fois le même
                // rendez-vous proposé : on ne recrée pas ce qui existe.
                $seen->execute([$starts]);
                if ($seen->fetch()) { $skipped++; continue; }
                [$dayLabel, $timeLabel] = slot_labels($starts);
                $ins->execute([$dayLabel, $timeLabel, min(255, $order), $starts, $dur, $loc]);
                $made++;
            }
        }
        audit_log('slots_created', 'agenda', $from . ' → ' . $to, ['crees' => $made, 'ignores' => $skipped]);
        out(['ok' => true, 'created' => $made, 'skipped' => $skipped]);
    }
    if ($method === 'DELETE' && preg_match('#^/agenda-slots/(\d+)$#', $path, $m)) {
        ensure_slots_schema();
        $id = (int) $m[1];
        $st = db()->prepare('SELECT * FROM cd_agenda_slots WHERE id = ?');
        $st->execute([$id]);
        $slot = $st->fetch();
        if (!$slot) out(['error' => 'not_found'], 404);
        // Un créneau réservé ne se supprime pas en silence : le candidat a reçu
        // une confirmation. Il faut d'abord annuler le rendez-vous.
        if ((int) $slot['is_booked'] === 1) {
            out(['error' => 'booked', 'message' => 'Ce créneau est réservé par ' . ((string) $slot['booked_by'] ?: 'un candidat') . '. Annulez le rendez-vous avant de le retirer.'], 409);
        }
        db()->prepare('DELETE FROM cd_agenda_slots WHERE id = ?')->execute([$id]);
        audit_log('slot_deleted', 'agenda', (string) $slot['starts_at']);
        out(['ok' => true]);
    }

    if ($method === 'GET' && $path === '/priorities') {
        // Le navigateur n'écrit aucun libellé ni délai en dur : il les lit ici.
        // Même source pour les badges et pour l'écran de réglages.
        $names = [];
        try {
            foreach (db()->query('SELECT id, name FROM crm_documents')->fetchAll() as $d) $names[(int) $d['id']] = (string) $d['name'];
        } catch (Throwable $e) { /* bibliothèque absente : pas de nom */ }
        $formNames = [];
        try {
            foreach (db()->query('SELECT id, name FROM crm_forms')->fetchAll() as $f) $formNames[(int) $f['id']] = (string) $f['name'];
        } catch (Throwable $e) { /* questionnaires absents : pas de nom */ }
        // Textes d'origine : permettent de rétablir le modèle proposé depuis
        // l'écran de réglages, même après un enregistrement à blanc.
        $defs = [];
        foreach (priority_tiers(false) as $d) $defs[$d['code']] = $d;
        out(['tiers' => array_map(static function (array $t) use ($names, $formNames, $defs): array {
            $doc = (int) $t['documentId'];
            return [
                'code' => $t['code'], 'label' => $t['label'], 'range' => $t['range'],
                // Seuil numérique : l'écran des paramètres doit pouvoir dire si un
                // questionnaire pondéré peut seulement atteindre ce palier.
                'minScore' => (int) $t['minScore'],
                'action' => $t['action'], 'delayLabel' => $t['delayLabel'], 'amount' => (int) $t['amount'],
                // Vrai = à la validation d'un rappel, le suivant est reposé.
                'repeat' => !empty($t['repeat']),
                'documentId' => $doc, 'documentName' => $doc > 0 ? ($names[$doc] ?? "document #$doc") : '',
                // Questionnaire joint à la réponse : lien connecté dans l'e-mail.
                'formId' => (int) ($t['formId'] ?? 0),
                'formName' => (int) ($t['formId'] ?? 0) > 0 ? ($formNames[(int) $t['formId']] ?? 'questionnaire #' . (int) $t['formId']) : '',
                'mailSubject' => $t['mailSubject'], 'mailBody' => $t['mailBody'],
                // « classement » : l'e-mail est proposé dès que le candidat est classé.
                // « rappel » : il attend le contact téléphonique.
                'mailTrigger' => (string) $t['mailTrigger'],
                'hasMail' => trim((string) $t['mailSubject']) !== '',
                'defaultMailSubject' => (string) ($defs[$t['code']]['mailSubject'] ?? ''),
                'defaultMailBody' => (string) ($defs[$t['code']]['mailBody'] ?? ''),
            ];
        }, priority_tiers())]);
    }

    /* E-mail de priorité, préparé mais PAS envoyé : le consultant relit puis
       déclenche l'envoi lui-même (POST /messages avec attachDocumentId). */
    if ($method === 'GET' && $path === '/priority-mail') {
        ensure_crm_marketing_schema();
        $name = trim((string) ($_GET['candidate'] ?? ''));
        if ($name === '') out(['ok' => false, 'reason' => 'bad_request'], 422);
        $st = db()->prepare('SELECT * FROM crm_candidates WHERE name = ? LIMIT 1');
        $st->execute([$name]);
        $c = $st->fetch();
        if (!$c) out(['ok' => false, 'reason' => 'not_found'], 404);
        $tier = priority_tier((string) ($c['priority'] ?? ''));
        if (!$tier) out(['ok' => false, 'reason' => 'no_priority']);
        if (trim((string) $tier['mailSubject']) === '') out(['ok' => false, 'reason' => 'no_template', 'code' => $tier['code']]);
        $email = trim((string) ($c['email'] ?? ''));
        $stage = '';
        try {
            $sq = db()->prepare('SELECT name FROM crm_stages WHERE position = ? LIMIT 1');
            $sq->execute([(int) ($c['stage_idx'] ?? 0)]);
            $stage = (string) ($sq->fetchColumn() ?: '');
        } catch (Throwable $e) { /* étape inconnue : variable vide */ }
        $vars = [
            'prenom' => trim(explode(' ', trim((string) $c['name']))[0] ?? ''),
            'nom' => (string) $c['name'], 'email' => $email,
            'zone' => (string) ($c['zone'] ?? ''), 'etape' => $stage,
            'date' => (new DateTime('now', new DateTimeZone('Europe/Brussels')))->format('d/m/Y'),
            'portail' => crm_portal_url(), 'formulaire' => '',
        ];
        $docId = (int) $tier['documentId'];
        $docName = '';
        if ($docId > 0) {
            $dq = db()->prepare('SELECT name FROM crm_documents WHERE id = ?');
            $dq->execute([$docId]);
            $docName = (string) ($dq->fetchColumn() ?: '');
        }
        // Questionnaire joint à la réponse : même bouton connecté que les
        // e-mails d'étape (deeplink #form=<id>&u=&k=, accès portail réémis).
        // Sans e-mail sur la fiche, pas de lien — il n'y aurait personne pour
        // s'y connecter.
        $formId = (int) ($tier['formId'] ?? 0);
        $formName = '';
        // Un lien absent sans un mot est indébuggable : on dit pourquoi.
        $formIssue = '';
        if ($formId > 0) {
            try {
                $fq = db()->prepare('SELECT name FROM crm_forms WHERE id = ?');
                $fq->execute([$formId]);
                $formName = (string) ($fq->fetchColumn() ?: '');
            } catch (Throwable $e) { /* table absente : traité ci-dessous */ }
            if ($formName === '') {
                $formIssue = "Le questionnaire réglé sur la priorité " . $tier['code'] . " n'existe plus — choisissez-en un autre dans Paramètres → Priorités.";
            } elseif ($email === '') {
                $formIssue = "Pas de lien : ce candidat n'a pas d'adresse e-mail sur sa fiche.";
            } else {
                $vars['formulaire'] = form_mail_link($formId, $email, (string) ($c['name'] ?? ''));
                if ($vars['formulaire'] === '') {
                    $formIssue = "Le lien du questionnaire n'a pas pu être créé — réessayez, et prévenez-nous si cela persiste.";
                }
            }
        }
        // Déjà parti ? On regarde l'étiquette laissée par le précédent envoi.
        $sentAt = '';
        try {
            $mq = db()->prepare("SELECT created_at FROM crm_messages
                                  WHERE prospect = ? AND tags LIKE ? AND status = 'envoye'
                                  ORDER BY id DESC LIMIT 1");
            $mq->execute([$name, '%Priorité ' . $tier['code'] . '%']);
            $sentAt = (string) ($mq->fetchColumn() ?: '');
        } catch (Throwable $e) { /* journal indisponible */ }
        // Langue du candidat : modèle traduit AVANT les variables, date et nom
        // d'étape dans sa langue. `lang`/`translated` partent avec l'aperçu,
        // qui dit dans quelle langue le message va partir.
        $lang = tr_lang($c['lang'] ?? 'fr');
        $mSubj = (string) $tier['mailSubject'];
        $mBody = (string) $tier['mailBody'];
        $translated = true;
        if ($lang !== 'fr') {
            $mSubj = tr_text(db(), $mSubj, $lang);
            $mBody = tr_text(db(), $mBody, $lang);
            $translated = tr_available(db(), (string) $tier['mailSubject'], $lang) && tr_available(db(), (string) $tier['mailBody'], $lang);
            $vars['etape'] = tr_text(db(), $vars['etape'], $lang);
            $vars['date'] = tr_date(time(), $lang, false);
        }
        $libQ = ['fr' => '👉 Remplir le questionnaire', 'nl' => '👉 De vragenlijst invullen', 'en' => '👉 Fill in the questionnaire'][$lang];
        out([
            'ok' => true, 'code' => $tier['code'], 'label' => $tier['label'],
            'to' => $email, 'subject' => followup_apply_vars($mSubj, $vars),
            'lang' => $lang, 'translated' => $translated,
            // {formulaire} dans le modèle, sinon le bouton part en pied d'e-mail :
            // un questionnaire choisi et jamais proposé n'aurait servi à rien.
            'body' => followup_apply_vars($mBody, $vars)
                . ($vars['formulaire'] !== '' && strpos((string) $tier['mailBody'], '{formulaire}') === false
                    ? "\n\n" . $libQ . ' : ' . $vars['formulaire'] : ''),
            'documentId' => $docId, 'documentName' => $docName, 'sentAt' => $sentAt,
            'formId' => $formId, 'formName' => $formName, 'formIssue' => $formIssue,
            // Date proposée pour le point suivant : le délai de la priorité,
            // ramené sur un créneau ouvré. L'envoi ne doit pas laisser le
            // dossier sans prochaine échéance.
            'nextAt' => (($n = priority_due_at($tier['code'])) ? $n->format('Y-m-d') : ''),
        ]);
    }
    /* ---- Journées d'immersion (côté CRM, authentifié) ---- */
    if ($method === 'GET' && $path === '/immersions') {
        $cand = trim((string) ($_GET['candidate'] ?? ''));
        out(['days' => immersion_days($cand !== '' ? $cand : null)]);
    }

    if ($method === 'POST' && $path === '/immersions') {
        ensure_immersion_schema();
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $cand = trim((string) ($b['candidate'] ?? ''));
        $date = trim((string) ($b['date'] ?? ''));
        if ($cand === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) out(['error' => 'bad_input', 'message' => 'Candidat et date sont obligatoires.'], 422);
        // Au moins un accompagnant, sinon la journée ne produira jamais
        // d'évaluation et restera une ligne morte dans la fiche.
        $hosts = is_array($b['hosts'] ?? null) ? $b['hosts'] : [];
        $propres = [];
        foreach (array_slice($hosts, 0, 10) as $h) {
            if (!is_array($h)) continue;
            $nom = mb_substr(trim((string) ($h['name'] ?? '')), 0, 190);
            $mail = strtolower(trim((string) ($h['email'] ?? '')));
            if ($nom === '' || !filter_var($mail, FILTER_VALIDATE_EMAIL)) continue;
            $propres[] = ['name' => $nom, 'role' => mb_substr(trim((string) ($h['role'] ?? '')), 0, 120), 'email' => $mail];
        }
        if (!$propres) out(['error' => 'hosts_manquants', 'message' => "Indiquez au moins un accompagnant, avec son nom et une adresse e-mail valide."], 422);

        $oppId = isset($b['oppId']) && $b['oppId'] !== null ? (int) $b['oppId'] : null;
        $spot = mb_substr(trim((string) ($b['spot'] ?? '')), 0, 190);
        db()->prepare('INSERT INTO crm_immersion_days (candidate, day_date, opp_id, spot_label, created_by) VALUES (?,?,?,?,?)')
            ->execute([$cand, $date, $oppId ?: null, $spot, (string) ((crm_current_user()['name'] ?? '') ?: 'CRM')]);
        $dayId = (int) db()->lastInsertId();
        $envoyes = 0; $rates = [];
        foreach ($propres as $h) {
            // Jeton provisoire à l'insertion : immersion_envoyer_lien le
            // remplace en émettant le vrai. Une ligne ne reste jamais sans
            // jeton, même si l'envoi du message échoue.
            $tmp = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            db()->prepare('INSERT INTO crm_immersion_evals (day_id, host_name, host_role, host_email, token_hash, expires_at)
                           VALUES (?,?,?,?,?, (NOW() + INTERVAL 30 DAY))')
                ->execute([$dayId, $h['name'], $h['role'], $h['email'], immersion_token_hash($tmp)]);
            if (immersion_envoyer_lien((int) db()->lastInsertId())) $envoyes++; else $rates[] = $h['email'];
        }
        audit_log('immersion_day_created', 'candidate', $cand, ['date' => $date, 'hosts' => count($propres)]);
        $days = immersion_days($cand);
        out(['ok' => true, 'days' => $days, 'sent' => $envoyes, 'failed' => $rates]);
    }

    if ($method === 'POST' && preg_match('#^/immersions/(\d+)/relance$#', $path, $m)) {
        ensure_immersion_schema();
        $ok = immersion_envoyer_lien((int) $m[1]);
        out($ok ? ['ok' => true] : ['ok' => false, 'error' => 'envoi_impossible', 'message' => "Le lien n'a pas pu être renvoyé — vérifiez l'adresse et la configuration SMTP."], $ok ? 200 : 400);
    }

    if ($method === 'DELETE' && preg_match('#^/immersions/(\d+)$#', $path, $m)) {
        ensure_immersion_schema();
        $id = (int) $m[1];
        $st = db()->prepare('SELECT candidate FROM crm_immersion_days WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        $cand = (string) ($st->fetchColumn() ?: '');
        // Les évaluations déjà rendues ne s'effacent pas avec la journée :
        // une décision transmise au responsable ne doit pas disparaître d'un
        // clic. On refuse, et on le dit.
        $q = db()->prepare('SELECT COUNT(*) FROM crm_immersion_evals WHERE day_id = ? AND submitted_at IS NOT NULL');
        $q->execute([$id]);
        if ((int) $q->fetchColumn() > 0) out(['error' => 'deja_evaluee', 'message' => 'Cette journée porte déjà une évaluation rendue — elle ne peut plus être supprimée.'], 409);
        db()->prepare('DELETE FROM crm_immersion_evals WHERE day_id = ?')->execute([$id]);
        db()->prepare('DELETE FROM crm_immersion_days WHERE id = ?')->execute([$id]);
        audit_log('immersion_day_deleted', 'candidate', $cand, ['id' => $id]);
        out(['ok' => true, 'days' => immersion_days($cand)]);
    }

    if ($method === 'GET' && $path === '/leads-silence/apercu') {
        // À blanc : ce que le prochain passage ferait, sans rien envoyer ni
        // clôturer. Un réglage qui décide de fermer des dossiers doit pouvoir
        // se regarder avant d'être allumé.
        out(lead_silence_run(true));
    }

    if ($method === 'GET' && $path === '/reminders') {
        out(['reminders' => reminders_open()]);
    }
    /* Rappel posé à la main après une étape : « le candidat rappelle le … » ou
       « nous le rappelons le … ». Même file que les rappels automatiques, donc
       même agenda, même « Actions requises », même bouton « 📞 Fait ». */
    if ($method === 'POST' && $path === '/reminders') {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $name = trim((string) ($b['candidate'] ?? ''));
        $due = trim((string) ($b['dueAt'] ?? ''));
        if ($name === '' || $due === '') out(['error' => 'bad_body'], 422);
        // Une date sans heure vaut 9 h, pas minuit : un rappel à 00:00 serait
        // affiché « en retard » dès sa création.
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $due)) $due .= ' 09:00:00';
        $d = crm_datetime_or_null($due);
        if ($d === null) out(['error' => 'bad_date'], 422);
        ensure_reminders_schema();
        ensure_crm_marketing_schema();
        $reason = mb_substr(trim((string) ($b['reason'] ?? 'Rappel')), 0, 160) ?: 'Rappel';
        // La priorité du candidat suit le rappel : le badge et l'e-mail proposé
        // après l'appel restent cohérents avec sa fiche.
        $prio = '';
        try {
            $st = db()->prepare('SELECT priority FROM crm_candidates WHERE name = ? LIMIT 1');
            $st->execute([$name]);
            $prio = (string) ($st->fetchColumn() ?: '');
        } catch (Throwable $e) { /* colonne absente : rappel sans priorité */ }
        $u = crm_current_user();
        db()->prepare('INSERT INTO crm_reminders (candidate, due_at, reason, priority, zone, created_by) VALUES (?,?,?,?,?,?)')
            ->execute([$name, $d, $reason, $prio, candidate_zone($name), mb_substr((string) ($u['name'] ?? ''), 0, 160)]);
        // La décision qu'on vient de prendre remplace la précédente.
        reminders_supersede($name, (int) db()->lastInsertId());
        audit_log('reminder_created', 'candidate', $name, ['reason' => $reason, 'dueAt' => $d]);
        reminders_gcal_sync();
        out(['ok' => true, 'reminders' => reminders_open()]);
    }
    if ($method === 'POST' && preg_match('#^/reminders/(\d+)/done$#', $path, $m)) {
        ensure_reminders_schema();
        $u = crm_current_user();
        // Le rappel traité est lu AVANT d'être refermé : c'est lui qui porte le
        // candidat et la priorité dont dépend le rappel suivant.
        $st = db()->prepare('SELECT candidate, priority FROM crm_reminders WHERE id = ? LIMIT 1');
        $st->execute([(int) $m[1]]);
        $row = $st->fetch();
        db()->prepare("UPDATE crm_reminders SET status = 'fait', done_at = NOW(), done_by = ? WHERE id = ? AND status = 'ouvert'")
            ->execute([mb_substr((string) ($u['name'] ?? ''), 0, 160), (int) $m[1]]);
        // « Fait » veut dire fait. Les priorités C et D reposaient aussitôt un
        // rappel identique (« Relance périodique ») : la ligne disparaissait et
        // réapparaissait dans la même seconde, et le consultant en concluait —
        // à raison — que le bouton ne marchait pas. Le classement A/B/C/D a été
        // retiré du produit ; sa relance cyclique le suivait de peu.
        //
        // Ce qu'on veut revoir se replanifie à la main, comme tout le reste.
        audit_log('reminder_done', 'reminder', (string) $m[1], ['candidat' => (string) ($row['candidate'] ?? '')]);
        reminders_gcal_sync();
        out(['ok' => true, 'rescheduled' => false, 'reminders' => reminders_open()]);
    }

    /* --- carrousel « En images » de la page franchise (fl_photos) --- */
    if ($method === 'GET' && $path === '/site-photos') {
        out(['ready' => photos_ready(), 'photos' => photos_all()]);
    }
    if ($method === 'POST' && $path === '/site-photos') {
        if (!photos_ready()) out(['error' => 'not_ready'], 409);
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        out(['ok' => true, 'id' => photo_save(null, $b)]);
    }
    if ($method === 'PUT' && preg_match('#^/site-photos/(\d+)$#', $path, $m)) {
        if (!photos_ready()) out(['error' => 'not_ready'], 409);
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        out(['ok' => true, 'id' => photo_save((int) $m[1], $b)]);
    }
    if ($method === 'DELETE' && preg_match('#^/site-photos/(\d+)$#', $path, $m)) {
        if (!photos_ready()) out(['error' => 'not_ready'], 409);
        db()->prepare('DELETE FROM fl_photos WHERE id = ?')->execute([(int) $m[1]]);
        out(['ok' => true]);
    }
    if ($method === 'POST' && preg_match('#^/site-photos/(\d+)/image$#', $path, $m)) {
        if (!photos_ready()) out(['error' => 'not_ready'], 409);
        out(photo_image((int) $m[1]));
    }

    /* --- carrousel « En vidéo » de la page franchise (fl_videos, 1 à 5) --- */
    if ($method === 'GET' && $path === '/site-videos') {
        out(['ready' => videos_ready(), 'portraitReady' => videos_portrait_ready(), 'videos' => videos_all()]);
    }
    if ($method === 'POST' && $path === '/site-videos') {
        if (!videos_ready()) out(['error' => 'not_ready'], 409);
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        out(['ok' => true, 'id' => video_save(null, $b)]);
    }
    if ($method === 'PUT' && preg_match('#^/site-videos/(\d+)$#', $path, $m)) {
        if (!videos_ready()) out(['error' => 'not_ready'], 409);
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        out(['ok' => true, 'id' => video_save((int) $m[1], $b)]);
    }
    if ($method === 'DELETE' && preg_match('#^/site-videos/(\d+)$#', $path, $m)) {
        if (!videos_ready()) out(['error' => 'not_ready'], 409);
        if ((int) db()->query('SELECT COUNT(*) FROM fl_videos')->fetchColumn() <= 1) {
            out(['error' => 'min_one', 'message' => 'Le carrousel garde toujours au moins une vidéo.'], 422);
        }
        $st = db()->prepare('SELECT url FROM fl_videos WHERE id = ?');
        $st->execute([(int) $m[1]]);
        video_unlink_upload((string) ($st->fetchColumn() ?: ''));
        db()->prepare('DELETE FROM fl_videos WHERE id = ?')->execute([(int) $m[1]]);
        out(['ok' => true]);
    }
    if ($method === 'POST' && $path === '/site-team-photo') {
        out(team_photo());
    }

    /* --- emplacements / opportunités d'ouverture (cd_opportunities) --- */
    // Situer les emplacements sans coordonnées (carte « Candidats par
    // emplacement ») — et une adresse précise pour le bouton « 📍 Localiser ».
    if ($method === 'POST' && $path === '/opportunities/geocode') {
        out(opp_geocoder());
    }
    if ($method === 'POST' && $path === '/geo/lieu') {
        $b = body();
        $budget = 4;
        $pos = opp_geo_trouver((string) ($b['city'] ?? ''), (string) ($b['postalCode'] ?? ''), (string) ($b['spot'] ?? ''), $budget);
        if (!$pos) out(['ok' => false, 'error' => 'introuvable'], 404);
        out(['ok' => true, 'lat' => round($pos['lat'], 6), 'lng' => round($pos['lng'], 6)]);
    }
    if ($method === 'GET' && $path === '/opportunities') {
        crm_opp_noms_2026_10();
        out(['opportunities' => opps_all()]);
    }
    if ($method === 'POST' && $path === '/opportunities') {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $id = opp_save(null, $b);
        // La fiche d'implantation (crm_loc) naît AVEC l'emplacement. Elle
        // n'était semée qu'à l'ouverture de l'écran Implantations : un
        // emplacement tout neuf n'affichait donc pas ses « chiffres du
        // dossier » tant que personne n'y était passé. Best-effort et
        // idempotent — un échec ici ne doit pas faire échouer la création.
        try { ensure_crm_loc_schema(); crm_loc_seed_from_opportunities(); } catch (Throwable $e) { /* semé plus tard */ }
        out(['ok' => true, 'id' => $id]);
    }
    if ($method === 'PUT' && preg_match('#^/opportunities/(\d+)$#', $path, $m)) {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        opp_save((int) $m[1], $b);
        out(['ok' => true]);
    }
    if ($method === 'POST' && preg_match('#^/opportunities/(\d+)/retenir$#', $path, $m)) {
        $b = body();
        $name = trim((string) ($b['candidate'] ?? ''));
        if ($name === '') out(['error' => 'bad_body'], 422);
        out(opp_retenir((int) $m[1], $name));
    }
    if ($method === 'POST' && preg_match('#^/opportunities/(\d+)/liberer$#', $path, $m)) {
        out(opp_liberer((int) $m[1]));
    }
    if ($method === 'POST' && preg_match('#^/opportunities/(\d+)/archive$#', $path, $m)) {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        $arch = (is_array($b) && !empty($b['archived'])) ? 1 : 0;
        db()->prepare('UPDATE cd_opportunities SET archived = ? WHERE id = ?')->execute([$arch, (int) $m[1]]);
        out(['ok' => true]);
    }
    /* --- Zones de chalandise (codes postaux par emplacement) --- */
    if ($method === 'GET' && $path === '/opportunities/zones') {
        out(['zones' => opp_zones_toutes()]);
    }
    if ($method === 'PUT' && preg_match('#^/opportunities/(\d+)/zone$#', $path, $m)) {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b) || !is_array($b['cps'] ?? null)) out(['error' => 'bad_body'], 422);
        $r = opp_zone_ecrire((int) $m[1], $b['cps'], !array_key_exists('exclusif', $b) || !empty($b['exclusif']));
        out($r + (isset($r['ok']) ? ['zones' => opp_zones_toutes()] : []), isset($r['ok']) ? 200 : ($r['error'] === 'conflit' ? 409 : ($r['error'] === 'introuvable' ? 404 : 500)));
    }
    if ($method === 'DELETE' && preg_match('#^/opportunities/(\d+)$#', $path, $m)) {
        // Sa zone de chalandise part avec lui : ses codes redeviennent libres.
        opp_zone_schema();
        try { db()->prepare('DELETE FROM crm_opp_zone_cp WHERE opp_id = ?')->execute([(int) $m[1]]); db()->prepare('DELETE FROM crm_opp_zone WHERE opp_id = ?')->execute([(int) $m[1]]); } catch (Throwable $e) {}
        db()->prepare('DELETE FROM cd_opportunities WHERE id = ?')->execute([(int) $m[1]]);
        out(['ok' => true]);
    }
    if ($method === 'POST' && preg_match('#^/opportunities/(\d+)/photo$#', $path, $m)) {
        out(opp_photo((int) $m[1]));
    }
    if ($method === 'POST' && preg_match('#^/opportunities/(\d+)/market-file$#', $path, $m)) {
        $slot = (($_POST['slot'] ?? 'pre') === 'full') ? 'full' : 'pre';
        out(opp_market_file((int) $m[1], $slot));
    }
    if ($method === 'DELETE' && preg_match('#^/opportunities/(\d+)/market-file/(pre|full)$#', $path, $m)) {
        out(opp_market_clear((int) $m[1], $m[2]));
    }

    /* --- Annexes PDF par étape (jointes aux e-mails de clôture d'étape) --- */
    if ($method === 'GET' && $path === '/stage-files') {
        out(['files' => stage_files_all()]);
    }
    if ($method === 'POST' && $path === '/stage-files') {
        out(['id' => stage_file_upload($_POST)], 201);
    }
    // Langue d'une annexe déjà déposée (vide = toutes les langues).
    if ($method === 'PUT' && preg_match('#^/stage-files/(\d+)$#', $path, $m)) {
        if (!stage_files_lang_col()) out(['error' => 'schema', 'detail' => "La colonne de langue n'a pas pu être créée (privilège ALTER manquant)."], 500);
        $lg = stage_file_lang_clean(body()['lang'] ?? '');
        db()->prepare('UPDATE crm_stage_files SET lang = ? WHERE id = ?')->execute([$lg !== '' ? $lg : null, (int) $m[1]]);
        out(['ok' => true, 'lang' => $lg]);
    }
    // Un document de la bibliothèque devient une annexe de l'étape : il part
    // avec chaque e-mail de cette étape (aperçu d'étape, « Écrire », assistant
    // « Importer un fichier »). `lang` : la langue qu'elle sert ('' = toutes).
    if ($method === 'POST' && $path === '/stage-files/depuis-document') {
        $b = body();
        $docId = (int) ($b['documentId'] ?? 0);
        $stageIdx = (int) ($b['stageIdx'] ?? -1);
        if ($docId <= 0 || $stageIdx < 0) out(['ok' => false, 'error' => 'Document ou étape manquant.'], 400);
        $st = db()->prepare('SELECT name, file_path FROM crm_documents WHERE id = ?');
        $st->execute([$docId]);
        $d = $st->fetch();
        if (!$d || empty($d['file_path'])) out(['ok' => false, 'error' => "Seul un fichier téléversé (PDF, image) peut devenir une annexe d'étape."], 422);
        $ext = strtolower(pathinfo((string) $d['file_path'], PATHINFO_EXTENSION));
        $fichier = __DIR__ . '/../uploads/documents/' . basename((string) $d['file_path']);
        $r = annexe_etape_depuis_contenu($stageIdx, (string) $d['name'], $ext, is_file($fichier) ? (string) @file_get_contents($fichier) : '', (string) ($b['lang'] ?? ''));
        if (isset($r['error'])) out(['ok' => false, 'error' => $r['error']], 422);
        audit_log('stage_file_from_doc', 'stage', (string) $stageIdx, ['document' => $docId, 'annexe' => $r['id']]);
        out(['ok' => true, 'id' => $r['id']]);
    }
    // Retirer une annexe de l'étape (✕ de l'aperçu d'e-mail, après
    // confirmation) : elle ne part plus avec les e-mails de l'étape, mais le
    // fichier n'est jamais perdu — il reste (ou entre) dans la bibliothèque
    // des documents. Un document générique de même nom et de même taille y
    // est déjà : pas de doublon. Copie impossible : rien n'est retiré.
    if ($method === 'POST' && preg_match('#^/stage-files/(\d+)/retirer$#', $path, $m)) {
        ensure_upload_fallback_schema();
        $st = db()->prepare('SELECT * FROM crm_stage_files WHERE id = ?');
        $st->execute([(int) $m[1]]);
        $r = $st->fetch();
        if (!$r) out(['ok' => false, 'error' => 'Annexe introuvable (déjà retirée ?).'], 404);
        $data = contenu_annexe($r, 'stage-files');
        $nom = trim((string) ($r['name'] ?? '')) ?: 'annexe';
        $ext = strtolower(pathinfo((string) (($r['file_path'] ?? '') ?: $nom), PATHINFO_EXTENSION)) ?: 'pdf';
        $sansExt = (string) preg_replace('/\.' . preg_quote($ext, '/') . '$/i', '', $nom);
        $biblio = 'deja';
        if ($data !== '') {
            $deja = false;
            $q = db()->prepare("SELECT file_path FROM crm_documents WHERE prospect IS NULL AND file_path IS NOT NULL AND file_path <> '' AND (name = ? OR name = ?)");
            $q->execute([$nom, $sansExt]);
            foreach ($q->fetchAll(PDO::FETCH_COLUMN) as $fp) {
                $f = __DIR__ . '/../uploads/documents/' . basename((string) $fp);
                if (is_file($f) && filesize($f) === strlen($data)) { $deja = true; break; }
            }
            if (!$deja) {
                $u = crm_current_user();
                if (doc_depuis_contenu($nom, $ext, (string) ($r['mime'] ?: 'application/octet-stream'), $data, $u['name'] ?? null) === null) {
                    out(['ok' => false, 'error' => "Le fichier n'a pas pu être copié dans la bibliothèque (dossier des documents non inscriptible) : l'annexe reste sur l'étape."], 500);
                }
                $biblio = 'copie';
            }
        }
        if (!empty($r['file_path'])) @unlink(__DIR__ . '/../uploads/stage-files/' . basename((string) $r['file_path']));
        db()->prepare('DELETE FROM crm_stage_files WHERE id = ?')->execute([(int) $m[1]]);
        audit_log('stage_file_removed', 'stage', (string) $r['stage_idx'], ['annexe' => $nom, 'bibliotheque' => $biblio]);
        out(['ok' => true, 'bibliotheque' => $biblio]);
    }
    if ($method === 'DELETE' && preg_match('#^/stage-files/(\d+)$#', $path, $m)) {
        $row = db()->prepare('SELECT file_path FROM crm_stage_files WHERE id = ?');
        $row->execute([(int) $m[1]]);
        $fp = (string) ($row->fetchColumn() ?: '');
        if ($fp !== '') @unlink(__DIR__ . '/../uploads/stage-files/' . basename($fp));
        db()->prepare('DELETE FROM crm_stage_files WHERE id = ?')->execute([(int) $m[1]]);
        out(['ok' => true]);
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
        try { db()->prepare('DELETE FROM crm_doc_template_stages WHERE template_id = ?')->execute([(int) $m[1]]); } catch (Throwable $e) { /* pivot absent */ }
        db()->prepare('DELETE FROM crm_doc_templates WHERE id = ?')->execute([(int) $m[1]]);
        try { db()->prepare('UPDATE crm_doc_templates SET annexe_de = NULL, annexe_no = NULL WHERE annexe_de = ?')->execute([(int) $m[1]]); } catch (Throwable $e) { /* colonnes absentes */ }
        out(['ok' => true]);
    }

    /* --- Valeurs des variables de documents retenues pour un candidat : le
     * droit d'entrée saisi pour son DIP est celui de son contrat, généré
     * des semaines plus tard (client : « les 3 documents doivent être
     * cohérents »). --- */
    if ($method === 'GET' && $path === '/doc-valeurs') {
        out(['valeurs' => doc_valeurs_lire((string) ($_GET['prospect'] ?? ''))]);
    }
    if ($method === 'PUT' && $path === '/doc-valeurs') {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b) || !is_array($b['valeurs'] ?? null)) out(['error' => 'bad_body'], 422);
        out(['ok' => true, 'n' => doc_valeurs_ecrire((string) ($b['prospect'] ?? ''), $b['valeurs'])]);
    }

    /* --- Conditions du contrat : réseau, et adaptées par emplacement --- */
    if ($method === 'GET' && $path === '/doc-termes') {
        out(doc_termes_lire());
    }
    if ($method === 'PUT' && $path === '/doc-termes') {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b) || !is_array($b['valeurs'] ?? null)) out(['error' => 'bad_body'], 422);
        $n = doc_termes_ecrire((string) ($b['portee'] ?? ''), $b['valeurs']);
        if ($n < 0) out(['error' => 'portee'], 422);
        out(['ok' => true, 'n' => $n] + doc_termes_lire());
    }

    /* --- Annexes attachées à un modèle (ex. annexes d'un DIP) --- */
    if ($method === 'GET' && $path === '/template-files') {
        out(['files' => template_files_for((int) ($_GET['templateId'] ?? 0))]);
    }
    if ($method === 'POST' && $path === '/template-files') {
        out(['id' => template_file_upload($_POST)], 201);
    }
    if ($method === 'DELETE' && preg_match('#^/template-files/(\d+)$#', $path, $m)) {
        ensure_template_files_table();
        $row = db()->prepare('SELECT file_path FROM crm_template_files WHERE id = ?');
        $row->execute([(int) $m[1]]);
        $fp = (string) ($row->fetchColumn() ?: '');
        if ($fp !== '') @unlink(__DIR__ . '/../uploads/template-files/' . basename($fp));
        db()->prepare('DELETE FROM crm_template_files WHERE id = ?')->execute([(int) $m[1]]);
        out(['ok' => true]);
    }

    /* --- Documents générés (le Lexique) --- */
    if ($method === 'GET' && $path === '/documents') {
        out(['documents' => documents_all($_GET)]);
    }
    /* Annexes du dossier candidat fusionnées en UN PDF (impression du document
     * de suivi) : PDF importés page à page (FPDI embarqué), images posées en
     * pleine page. Un fichier illisible devient une page d'avertissement au
     * lieu de faire échouer toute la fusion. */
    if ($method === 'GET' && $path === '/documents/annexes.pdf') {
        $prospect = trim((string) ($_GET['prospect'] ?? ''));
        if ($prospect === '') out(['error' => 'prospect_required'], 422);
        if (!defined('FPDF_FONTPATH')) define('FPDF_FONTPATH', __DIR__ . '/lib/fpdf/font/');
        require_once __DIR__ . '/lib/fpdf/fpdf.php';
        spl_autoload_register(function ($class) {
            if (strpos($class, 'setasign\\Fpdi\\') === 0) {
                $f = __DIR__ . '/lib/fpdi/src/' . str_replace('\\', '/', substr($class, strlen('setasign\\Fpdi\\'))) . '.php';
                if (is_file($f)) require $f;
            }
        });
        $st = db()->prepare('SELECT name, file_path, mime FROM crm_documents WHERE prospect = ? AND file_path IS NOT NULL AND file_path <> \'\' ORDER BY created_at, id');
        $st->execute([$prospect]);
        $rows = $st->fetchAll();
        $lat = fn (string $s): string => (string) @iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $s);
        $pdf = new \setasign\Fpdi\Fpdi();
        $pages = 0;
        foreach ($rows as $r) {
            $file = __DIR__ . '/../uploads/documents/' . basename((string) $r['file_path']);
            if (!is_file($file)) continue;
            $mime = strtolower((string) ($r['mime'] ?? ''));
            try {
                if ($mime === 'application/pdf') {
                    $n = $pdf->setSourceFile($file);
                    for ($i = 1; $i <= $n; $i++) {
                        $tpl = $pdf->importPage($i);
                        $sz = $pdf->getTemplateSize($tpl);
                        $pdf->AddPage($sz['width'] > $sz['height'] ? 'L' : 'P', [$sz['width'], $sz['height']]);
                        $pdf->useTemplate($tpl);
                        $pages++;
                    }
                } elseif (strpos($mime, 'image/') === 0 && $mime !== 'image/webp') {
                    $pdf->AddPage();
                    $pdf->SetFont('helvetica', '', 9);
                    $pdf->Cell(0, 6, $lat((string) $r['name']), 0, 1);
                    $pdf->Image($file, 10, 20, 190);
                    $pages++;
                }
            } catch (Throwable $e) {
                // PDF chiffré / trop récent pour la fusion : page d'avertissement.
                $pdf->AddPage();
                $pdf->SetFont('helvetica', 'B', 12);
                $pdf->Cell(0, 10, $lat('Annexe non fusionnable : ' . (string) $r['name']), 0, 1);
                $pdf->SetFont('helvetica', '', 10);
                $pdf->MultiCell(0, 6, $lat('Ce fichier n\'a pas pu être intégré (protégé ou format non pris en charge). Ouvrez-le depuis l\'onglet Documents du CRM pour l\'imprimer séparément.'));
                $pages++;
            }
        }
        if ($pages === 0) out(['error' => 'no_annexes', 'message' => 'Aucune annexe imprimable pour ce candidat.'], 404);
        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="annexes-' . preg_replace('/[^A-Za-z0-9]+/', '-', $prospect) . '.pdf"');
        echo $pdf->Output('S');
        exit;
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
        $docId = document_save($b, $u['name'] ?? null);
        audit_log('document_saved', 'document', mb_substr((string) ($b['name'] ?? ''), 0, 190), ['prospect' => (string) ($b['prospect'] ?? ''), 'status' => (string) ($b['status'] ?? '')]);
        out(['ok' => true, 'id' => $docId]);
    }
    if ($method === 'PUT' && preg_match('#^/documents/(\d+)/status$#', $path, $m)) {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        $statuses = ['brouillon', 'genere', 'envoye', 'signe'];
        $status = (is_array($b) && in_array($b['status'] ?? '', $statuses, true)) ? $b['status'] : null;
        if ($status === null) out(['error' => 'bad_status'], 422);
        db()->prepare('UPDATE crm_documents SET status = ? WHERE id = ?')->execute([$status, (int) $m[1]]);
        out(['ok' => true]);
    }
    if ($method === 'POST' && $path === '/documents/upload') {
        $u = crm_current_user();
        out(['ok' => true, 'id' => doc_upload($_POST, $u['name'] ?? null)]);
    }
    if ($method === 'POST' && preg_match('#^/documents/(\d+)/analyze$#', $path, $m)) {
        out(ai_analyze((int) $m[1]));
    }
    /* Mini bouton « Corriger » des annotations : orthographe + mise en forme
     * par l'IA (même clé/modèle que l'analyse de documents), sens préservé. */
    /* ---- Langue du candidat : traduction des modèles (lib/traduction.php) ----
     * Le navigateur envoie les gabarits FRANÇAIS (variables non remplacées) ;
     * le serveur rend leur version NL/EN : relue si l'équipe l'a corrigée,
     * sinon traduite par l'IA et mise en cache. `ok` = tout est réellement
     * traduit — sinon l'aperçu le dit au lieu d'envoyer du français en
     * silence. */
    if ($method === 'POST' && $path === '/translate') {
        $b = body();
        $lang = tr_lang($b['lang'] ?? 'fr');
        $textes = array_values(array_map('strval', array_slice((array) ($b['textes'] ?? []), 0, 20)));
        // Un SMS se paie par tranche de 160 caractères : l'IA le sait.
        $genre = ($b['genre'] ?? '') === 'sms' ? 'sms' : '';
        $out = []; $manquants = 0; $ia = false;
        foreach ($textes as $t) {
            $avant = tr_available(db(), $t, $lang);
            $tr = tr_text(db(), $t, $lang, true, $genre);
            if (!$avant && tr_available(db(), $t, $lang)) $ia = true;
            if ($lang !== 'fr' && trim($t) !== '' && !tr_available(db(), $t, $lang)) $manquants++;
            $out[] = $tr;
        }
        out(['textes' => $out, 'ok' => $manquants === 0, 'manquants' => $manquants, 'ia' => $ia, 'aiConfigured' => (bool) ai_key()]);
    }
    /* Traduction PAR LOT de libellés courts (dossier d'implantation) : un
       seul appel IA pour ce qui manque au cache, au lieu d'un par libellé.
       Le contexte est choisi ici, jamais pris tel quel de la requête. */
    /* ---- Formulaires Facebook / Instagram ---- */
    // Connecter : vérifie le jeton (bonne application, bonnes permissions,
    // jeton de PAGE), la Page et ses formulaires, abonne la Page à
    // l'application (champ « leadgen ») et l'application à notre adresse de
    // rappel — les réglages que l'interface Meta cache le mieux. Chaque étape
    // dit ce qui va, ou ce qui manque, en clair ; `alerte` = ✓ avec réserve.
    //
    // Pourquoi tant de contrôles : un jeton tiré du « Graph API Explorer »
    // appartient à CETTE application-là. Tout répondait ✓ (la Page se lit,
    // les formulaires aussi, l'abonnement « réussit »)… et c'est l'Explorer
    // qui était abonné : aucun webhook ne nous parvenait jamais.
    // « ⇄ Reprendre la connexion de Social & Ads » : son application, sa clé
    // secrète et le jeton de son utilisateur système deviennent ceux du CRM ;
    // l'écran lance ensuite « Connecter et tester » (qui en tire le jeton de
    // la Page, abonne la Page et l'adresse de rappel). La connexion d'avant
    // est GARDÉE (meta_avant_social) : « Revenir à l'application précédente ».
    // Même ouverture que le bloc Meta (tout compte connecté).
    if ($method === 'POST' && $path === '/meta/reprendre-social') {
        $soc = meta_social_connexion();
        if ($soc === null) out(['ok' => false, 'error' => "Social & Ads n'a pas de connexion Meta complète (application, clé secrète, jeton de l'utilisateur système)."], 409);
        $u = crm_current_user();
        // Déjà sur l'application de Social & Ads (double clic) : on ne remplace
        // pas la sauvegarde de l'ancienne par la nouvelle.
        if ((string) setting('meta_app_id') !== $soc['appId']) {
            setting_put('meta_avant_social', (string) json_encode(['appId' => (string) setting('meta_app_id'), 'appSecret' => (string) setting('meta_app_secret'),
                'pageToken' => (string) setting('meta_page_token'), 'at' => date('Y-m-d H:i:s'), 'par' => (string) ($u['name'] ?? '')], JSON_UNESCAPED_UNICODE));
        }
        setting_put('meta_app_id', $soc['appId']);
        setting_put('meta_app_secret', $soc['appSecret']);
        setting_put('meta_page_token', $soc['systemToken']);
        meta_connexion_publier();
        audit_log('meta_reprise_social', 'settings', 'meta', ['app' => $soc['appId']]);
        out(['ok' => true, 'settings' => settings_public()]);
    }
    if ($method === 'POST' && $path === '/meta/reprendre-social/annuler') {
        $av = meta_avant_social();
        if ($av === null) out(['ok' => false, 'error' => "Aucune connexion précédente n'est gardée."], 409);
        setting_put('meta_app_id', (string) ($av['appId'] ?? ''));
        if (trim((string) ($av['appSecret'] ?? '')) !== '') setting_put('meta_app_secret', (string) $av['appSecret']);
        if (trim((string) ($av['pageToken'] ?? '')) !== '') setting_put('meta_page_token', (string) $av['pageToken']);
        setting_put('meta_avant_social', '');
        meta_connexion_publier();
        if (trim((string) ($av['pageToken'] ?? '')) !== '') meta_connexion_put('page_token', (string) $av['pageToken'], true);
        // Le jeton système partagé était celui de Social & Ads : il ne vaut pas
        // pour l'application remise (le sien n'a jamais été gardé) — l'écran
        // redemande de le coller.
        foreach (['system_token' => true, 'system_token_type' => false, 'system_token_expire' => false] as $k => $sec) meta_connexion_put($k, '', $sec);
        audit_log('meta_reprise_social_annulee', 'settings', 'meta', ['app' => (string) ($av['appId'] ?? '')]);
        out(['ok' => true, 'settings' => settings_public()]);
    }
    if ($method === 'POST' && $path === '/meta/connect') {
        // Ouvert à tout compte connecté (décision client, oct. 2026 : « laisse
        // tout ouvert », l'équipe tient en un compte).
        $etapes = [];
        $page = (string) setting('meta_page_id');
        $jeton = (string) setting('meta_page_token');
        $appId = (string) setting('meta_app_id');
        $secret = (string) setting('meta_app_secret');
        $cbFixe = meta_callback_stored();
        $cb = meta_callback_url();
        $manque = array_keys(array_filter(['ID de la Page' => $page === '', 'jeton de la Page' => $jeton === '', "ID de l'application" => $appId === '', "secret de l'application" => $secret === '', 'adresse de rappel' => $cb === '']));
        if ($manque) out(['ok' => false, 'etapes' => [['titre' => 'Réglages', 'ok' => false, 'detail' => 'À renseigner : ' . implode(', ', $manque) . '.']]]);
        meta_connexion_publier();
        // Les réglages repartent avec le bilan : la connexion peut avoir figé
        // l'adresse de rappel ou remplacé le jeton. Un écran resté sur
        // l'ancien état renverrait au prochain « Enregistrer » une adresse
        // vide — et défigerait sans le savoir celle que Meta vient de vérifier.
        $fin = function () use (&$etapes): void {
            $ok = !in_array(false, array_column($etapes, 'ok'), true);
            audit_log('meta_connect', 'settings', 'meta', ['ok' => $ok]);
            out(['ok' => $ok, 'etapes' => $etapes, 'settings' => settings_public()]);
        };
        $appTok = $appId . '|' . $secret;

        // 1. Le jeton, lu par Meta avec le jeton de NOTRE application.
        $dbg = meta_graph('GET', 'debug_token', ['input_token' => $jeton], $appTok);
        if (!$dbg['ok']) {
            // Clé secrète erronée, Meta indisponible… On poursuit avec le
            // jeton tel quel, mais sans le ✓ : rien ne prouve qu'il est le bon.
            $etapes[] = ['titre' => 'Jeton', 'ok' => false, 'detail' => 'Vérification impossible — ' . $dbg['error'] . " On poursuit avec le jeton tel quel, sans pouvoir garantir qu'il appartient à votre application."];
        } else {
            $info = (array) ($dbg['data']['data'] ?? []);
            $type = strtoupper((string) ($info['type'] ?? ''));
            if (empty($info['is_valid'])) {
                $pourquoi = trim((string) ($info['error']['message'] ?? ''));
                $etapes[] = ['titre' => 'Jeton', 'ok' => false, 'detail' => 'Jeton invalide ou expiré' . ($pourquoi !== '' ? " ($pourquoi)" : '') . " — générez-en un nouveau (Business Suite → Utilisateurs système → Générer un jeton, en choisissant votre application) et collez-le dans « Jeton »."];
                $fin();
            }
            if ((string) ($info['app_id'] ?? '') !== $appId) {
                $autre = trim((string) ($info['application'] ?? ''));
                $etapes[] = ['titre' => 'Jeton', 'ok' => false, 'detail' => 'Ce jeton a été créé pour une autre application (souvent « Graph API Explorer ») — régénérez-le en choisissant votre application.'
                    . ($autre !== '' ? " Application du jeton : « $autre »." : '')];
                $fin();
            }
            $scopes = array_map('strval', (array) ($info['scopes'] ?? []));
            $absents = array_values(array_diff(['leads_retrieval', 'pages_manage_metadata', 'pages_show_list', 'pages_read_engagement', 'pages_manage_ads'], $scopes));
            $notes = []; $alerte = false;
            $exp = (int) ($info['expires_at'] ?? 0);
            // Jeton d'utilisateur à durée courte (Explorateur de l'API Graph :
            // une ou deux heures) : le CRM le prolonge lui-même avec la clé
            // secrète de l'app (60 jours) AVANT d'en tirer le jeton de la Page,
            // qui n'expire alors plus. Tiré du jeton court, le jeton de Page
            // mourait avec lui le soir même — et l'étape « Étendre » du
            // débogueur de Meta s'oubliait facilement.
            $prolonge = false;
            if ($type !== 'PAGE' && $exp > 0) {
                $l = meta_graph('GET', 'oauth/access_token', ['grant_type' => 'fb_exchange_token', 'client_id' => $appId,
                    'client_secret' => $secret, 'fb_exchange_token' => $jeton]);
                $long = $l['ok'] ? trim((string) ($l['data']['access_token'] ?? '')) : '';
                if ($long !== '') {
                    $jeton = $long;
                    $prolonge = true;
                    $exp = isset($l['data']['expires_in']) ? time() + (int) $l['data']['expires_in'] : 0;
                }
            }
            // Le jeton de l'utilisateur (système) — prolongé s'il le fallait —
            // rejoint la connexion partagée AVANT d'être échangé : Social &
            // Ads en a besoin (Pages des boutiques, comptes publicitaires), le
            // jeton de la Page qu'en tire le CRM ne lui suffit pas.
            if ($type !== 'PAGE') {
                meta_connexion_put('system_token', $jeton, true);
                meta_connexion_put('system_token_type', $type);
                meta_connexion_put('system_token_expire', $exp > 0 ? date('Y-m-d H:i:s', $exp) : '');
            }
            if ($type !== 'PAGE') {
                // Ce qui compte est le jeton de PAGE qu'on va en tirer : son
                // expiration est dite à l'étape suivante.
                if ($prolonge) $notes[] = 'Prolongé par le CRM' . ($exp > 0 ? ' jusqu\'au ' . date('d/m/Y', $exp) : '') . ' pour en tirer un jeton de Page durable.';
                elseif ($exp > 0) { $notes[] = 'Expire le ' . date('d/m/Y à H:i', $exp) . " — le CRM n'a pas pu le prolonger (clé secrète de l'application ?)."; $alerte = true; }
                else $notes[] = "N'expire jamais.";
            } elseif ($exp <= 0) $notes[] = "N'expire jamais.";
            else {
                $notes[] = 'Expire le ' . date('d/m/Y à H:i', $exp) . '.';
                if ($exp - time() < 7 * 86400) { $notes[] = "⚠ Dans moins de 7 jours : préférez le jeton d'un utilisateur système, qui n'expire pas."; $alerte = true; }
            }
            if (!in_array('ads_management', $scopes, true)) { $notes[] = '⚠ Sans ads_management, les leads arriveront sans le nom de leur campagne.'; $alerte = true; }
            $genre = $type === 'PAGE' ? 'Jeton de Page' : "Jeton d'utilisateur";
            $etapes[] = $absents
                ? ['titre' => 'Jeton', 'ok' => false, 'detail' => 'Permission' . (count($absents) > 1 ? 's manquantes' : ' manquante') . ' : ' . implode(', ', $absents)
                    . ' — régénérez le jeton en les cochant. ' . implode(' ', $notes)]
                : ['titre' => 'Jeton', 'ok' => true, 'alerte' => $alerte, 'detail' => "$genre de votre application, permissions requises présentes. " . implode(' ', $notes)];

            // 2. Les formulaires et l'abonnement exigent un jeton de PAGE ; la
            //    notice faisait coller celui d'un utilisateur système. On
            //    l'échange une fois pour toutes et on l'enregistre à sa place.
            if ($type !== 'PAGE') {
                $x = meta_graph('GET', $page, ['fields' => 'id,name,access_token'], $jeton);
                $pt = $x['ok'] ? trim((string) ($x['data']['access_token'] ?? '')) : '';
                if ($pt === '') {
                    $etapes[] = ['titre' => 'Jeton de la Page', 'ok' => false, 'detail' => "Ce jeton est celui d'un utilisateur : les formulaires et l'abonnement aux leads demandent un jeton de la Page, et Meta ne l'a pas donné"
                        . ($x['ok'] ? '' : ' (' . rtrim((string) $x['error'], '.') . ')')
                        . ". L'utilisateur système doit avoir la Page parmi ses ressources : Meta Business Suite → Paramètres → Utilisateurs système → l'utilisateur → Attribuer des ressources → Pages → la Page (contrôle total), puis régénérez son jeton."];
                    $fin();
                }
                if ($pt !== $jeton) setting_put('meta_page_token', $pt);
                $jeton = $pt;
                meta_connexion_put('page_token', $pt, true);
                // C'est CE jeton que le CRM garde : son expiration est la seule
                // qui compte pour les leads à venir.
                $dp = meta_graph('GET', 'debug_token', ['input_token' => $pt], $appTok);
                $pexp = $dp['ok'] ? (int) ($dp['data']['data']['expires_at'] ?? 0) : -1;
                $etapes[] = ['titre' => 'Jeton de la Page', 'ok' => true, 'alerte' => $pexp > 0,
                    'detail' => "Jeton d'utilisateur converti en jeton de la Page « " . (string) ($x['data']['name'] ?? $page) . ' » et enregistré à sa place.'
                        . ($pexp === 0 ? " Il n'expire pas."
                            : ($pexp > 0 ? ' ⚠ Il expire le ' . date('d/m/Y à H:i', $pexp) . " : collez le jeton d'un utilisateur système, ou vérifiez la clé secrète de l'application." : ''))];
            } elseif (isset($info['profile_id']) && (string) $info['profile_id'] !== $page) {
                $etapes[] = ['titre' => 'Jeton de la Page', 'ok' => false, 'detail' => "Ce jeton est le jeton d'une autre Page (" . (string) $info['profile_id'] . ", pas $page) — régénérez-le pour la bonne Page, ou corrigez l'ID de la Page."];
                $fin();
            }
            if ($type === 'PAGE') meta_connexion_put('page_token', $jeton, true);
        }

        // 3. La Page.
        $r = meta_graph('GET', $page, ['fields' => 'id,name'], $jeton);
        $etapes[] = ['titre' => 'Page Facebook', 'ok' => $r['ok'], 'detail' => $r['ok'] ? '« ' . ($r['data']['name'] ?? $page) . ' » — le jeton y donne accès.' : $r['error']];
        if ($r['ok']) {
            // 4. Ses formulaires, avec leur langue : c'est elle qui devient la
            //    langue du candidat (e-mails, espace candidat).
            $f = meta_graph('GET', "$page/leadgen_forms", ['fields' => 'id,name,status,locale', 'limit' => 100], $jeton);
            if (!$f['ok']) $etapes[] = ['titre' => 'Formulaires de prospects', 'ok' => false, 'detail' => $f['error']];
            else {
                $liste = array_values(array_filter((array) ($f['data']['data'] ?? []), 'is_array'));
                $n = count($liste);
                $noms = [];
                foreach (array_slice($liste, 0, 8) as $fo) {
                    $loc = trim((string) ($fo['locale'] ?? ''));
                    $etat = strtoupper((string) ($fo['status'] ?? ''));
                    $noms[] = '« ' . trim((string) ($fo['name'] ?? ($fo['id'] ?? '?'))) . ' »' . ($loc !== '' ? " ($loc)" : '')
                        . (in_array($etat, ['ARCHIVED', 'DELETED'], true) ? ' — archivé' : '');
                }
                $etapes[] = ['titre' => 'Formulaires de prospects', 'ok' => true, 'detail' => $n > 0
                    ? "$n formulaire" . ($n > 1 ? 's' : '') . ' lisible' . ($n > 1 ? 's' : '') . ' : ' . implode(', ', $noms)
                        . ($n > 8 ? ' et ' . ($n - 8) . ' autre' . ($n - 8 > 1 ? 's' : '') : '')
                        . ". Validez l'emplacement et la langue de chacun dans l'onglet Leads (« Formulaires à valider ») ; sans réglage, la langue déclarée chez Meta devient celle du candidat (nl_… → néerlandais, en_… → anglais, sinon français)."
                    : 'Aucun formulaire sur la Page pour l’instant — la connexion fonctionnera dès le premier.'];
            }
            // 5. Abonner la Page… puis VÉRIFIER : Meta répond « success » même
            //    quand le jeton appartient à une autre application — c'est
            //    alors celle-là qu'il abonne. On relit donc la liste.
            $a = meta_graph('POST', "$page/subscribed_apps", ['subscribed_fields' => 'leadgen'], $jeton);
            if (!$a['ok']) $etapes[] = ['titre' => 'Page abonnée aux leads', 'ok' => false, 'detail' => $a['error']];
            else {
                $v = meta_graph('GET', "$page/subscribed_apps", ['fields' => 'id,name,subscribed_fields'], $jeton);
                $nous = null; $autres = [];
                foreach ($v['ok'] ? (array) ($v['data']['data'] ?? []) : [] as $app) {
                    if (!is_array($app)) continue;
                    if ((string) ($app['id'] ?? '') === $appId) $nous = $app;
                    else $autres[] = '« ' . (string) ($app['name'] ?? ($app['id'] ?? '?')) . ' »';
                }
                $champs = $nous ? array_map(fn ($c) => is_array($c) ? (string) ($c['name'] ?? '') : (string) $c, (array) ($nous['subscribed_fields'] ?? [])) : [];
                if (!$v['ok']) $res = [false, 'Abonnement demandé, mais impossible de le vérifier — ' . $v['error']];
                elseif (!$nous) $res = [false, "Votre application ($appId) n'est pas parmi celles abonnées à la Page" . ($autres ? ' (' . implode(', ', $autres) . ')' : '')
                    . ' : le jeton appartient sans doute à une autre application, et aucun lead ne vous parviendra.'];
                elseif (!in_array('leadgen', $champs, true)) $res = [false, 'Votre application est abonnée à la Page, mais pas au champ « leadgen » : aucun lead ne lui parviendra.'];
                else $res = [true, 'La Page envoie ses nouveaux leads à votre application (abonnement « leadgen » vérifié).'];
                $etapes[] = ['titre' => 'Page abonnée aux leads', 'ok' => $res[0], 'detail' => $res[1]];
            }
        }

        // 6. L'adresse de rappel. Proposée d'office (rien d'enregistré), elle
        //    vient d'un en-tête Host reçu par l'API franchise — falsifiable :
        //    on exige https et le domaine du CRM. Vérifiée par Meta, elle est
        //    FIGÉE : le rattrapage n'utilisera plus qu'elle, et un Host forgé
        //    plus tard sur l'API franchise ne détournera plus rien.
        $refus = $cbFixe === '' ? meta_callback_refus($cb) : null;
        if ($refus !== null) {
            $etapes[] = ['titre' => 'Adresse de rappel', 'ok' => false, 'detail' => "L'adresse proposée ($cb) n'est pas retenue : $refus. "
                . "Saisissez l'adresse de l'API de la page franchise suivie de /meta/leads dans « Adresse de rappel », enregistrez, puis recommencez."];
        } else {
            $s = meta_graph('POST', "$appId/subscriptions", ['object' => 'page', 'callback_url' => $cb, 'fields' => 'leadgen', 'verify_token' => meta_verify_token(), 'include_values' => 'true'], $appTok);
            if ($s['ok'] && $cbFixe !== $cb) setting_put('meta_callback_url', $cb);
            if ($s['ok']) meta_connexion_put('webhook_url', $cb);
            // Première connexion réussie : dans trois jours, le rattrapage
            // horaire ne verra plus que des leads arrivés depuis (meta_cron_ouvert).
            if ($s['ok'] && setting('meta_connecte_le') === null) setting_put('meta_connecte_le', date('Y-m-d H:i:s'));
            $etapes[] = ['titre' => 'Adresse de rappel', 'ok' => $s['ok'], 'detail' => $s['ok']
                ? "Meta a vérifié $cb et y enverra chaque lead." . ($cbFixe === '' ? ' Adresse retenue : le rattrapage passera désormais par elle seule.' : '')
                : $s['error'] . " (adresse : $cb)"];
        }
        $fin();
    }
    // Rattrapage, Rafraîchir, formulaires et journal : l'écran Leads, ouvert
    // à tout compte connecté comme le bloc Meta (décision client, oct. 2026).
    if ($method === 'POST' && $path === '/meta/sync') {
        $b = body();
        $jours = max(1, min(90, (int) ($b['jours'] ?? 7)));
        // Décide l'ouverture héritée AVANT que cet import n'écrive meta_sync_last.
        meta_cron_ouvert();
        // `silencieux` absent = comme avant (accusé et alerte à l'équipe).
        $r = meta_rattrapage($jours, !empty($b['silencieux']));
        // Import complet (rien d'écarté, rien en erreur) d'au moins trois
        // jours : l'historique que le rattrapage horaire verrait est traité,
        // il peut démarrer. En erreur, un lead serait retenté par lui — avec
        // accusé : on attend.
        if (!empty($r['ok']) && empty($r['error']) && $jours >= 3 && (int) ($r['restants'] ?? 0) === 0 && (int) ($r['erreurs'] ?? 0) === 0
            && setting('meta_cron_ouvert') === null) {
            setting_put('meta_cron_ouvert', date('Y-m-d H:i:s'));
        }
        // Les réglages repartent avec le bilan : l'écran dit si le rattrapage
        // horaire a démarré.
        out($r + ['settings' => settings_public()]);
    }
    // « ↻ Rafraîchir » de l'écran Leads : le rattrapage horaire du cron (trois
    // jours), tout de suite. Tant qu'il n'a pas démarré (meta_cron_ouvert),
    // il tourne SILENCIEUX : les leads d'avant la connexion ne reçoivent pas
    // d'accusé avant que les formulaires soient validés. Démarré, il prévient
    // comme le cron. Il n'ouvre rien lui-même (c'est l'import de l'historique
    // qui le fait) et ne touche ni à meta_cron_last ni au bilan du cron.
    if ($method === 'POST' && $path === '/meta/refresh') {
        if (!meta_configured()) {
            out(['ok' => false, 'error' => 'Connexion Meta non réglée — Paramètres → Intégrations.', 'settings' => settings_public()]);
        }
        // Décidé UNE fois, avant que ce passage n'écrive meta_sync_last (dont
        // meta_cron_ouvert tire la reprise d'une installation ancienne).
        $silencieux = meta_cron_ouvert() === null;
        try { $r = meta_rattrapage(3, $silencieux); } catch (Throwable $e) { $r = ['ok' => false, 'error' => $e->getMessage()]; }
        $r['silencieux'] = $silencieux;
        out($r + ['settings' => settings_public()]);
    }
    // Fichier de leads exporté de Meta (plus de 90 jours : l'API ne les rend
    // plus) : l'écran lit le fichier et envoie ses lignes par lots ; l'API
    // franchise les traite comme des leads Meta (fl_meta_fichier). Silencieux
    // sauf demande.
    if ($method === 'POST' && $path === '/meta/fichier') {
        $b = body();
        $lignes = array_values(array_filter((array) ($b['lignes'] ?? []), 'is_array'));
        if (!$lignes) out(['ok' => false, 'error' => 'Aucune ligne reçue.'], 400);
        @set_time_limit(300);
        $total = ['ok' => true, 'lus' => 0, 'crees' => 0, 'existants' => 0, 'sansEmail' => 0, 'enAttente' => 0, 'deja' => 0, 'erreurs' => 0, 'sansId' => 0, 'error' => null];
        foreach (array_chunk(array_slice($lignes, 0, 500), 100) as $lot) {
            $d = meta_appel_franchise('/meta/fichier', ['lignes' => $lot, 'silencieux' => !array_key_exists('silencieux', $b) || !empty($b['silencieux'])]);
            if (empty($d['ok'])) { $total['ok'] = $total['lus'] > 0; $total['error'] = (string) ($d['error'] ?? 'échec'); break; }
            foreach (['lus', 'crees', 'existants', 'sansEmail', 'enAttente', 'deja', 'erreurs', 'sansId'] as $k) $total[$k] += (int) ($d[$k] ?? 0);
        }
        if ($total['crees'] > 0) audit_log('meta_fichier', 'lead', 'fichier Meta', ['crees' => $total['crees'], 'lus' => $total['lus']]);
        out($total);
    }
    // « 🔍 Pourquoi des e-mails manquent ? » (écran Leads) : lecture seule.
    if ($method === 'GET' && $path === '/meta/diagnostic') {
        @set_time_limit(120);
        try { out(meta_diagnostic()); } catch (Throwable $e) { out(['ok' => false, 'error' => $e->getMessage()]); }
    }
    // « Récupérer e-mails et réponses » (écran Leads) : relit chez Meta les
    // leads dont les réponses n'ont jamais été gardées ; un lead « sans
    // e-mail » dont l'adresse se trouve devient une fiche. Silencieux sauf
    // demande (`silencieux: false`). Un passage = 40 leads ; l'écran enchaîne.
    if ($method === 'POST' && $path === '/meta/relire') {
        if (!meta_configured()) out(['ok' => false, 'error' => 'Connexion Meta non réglée — Paramètres → Intégrations.']);
        $b = body();
        $silencieux = !array_key_exists('silencieux', $b) || !empty($b['silencieux']);
        try { $r = meta_appel_franchise('/meta/relire', ['silencieux' => $silencieux]); } catch (Throwable $e) { $r = ['ok' => false, 'error' => $e->getMessage()]; }
        out($r);
    }
    // Leads en attente d'un formulaire tout juste validé (écran Leads, après
    // « Valider ») : un passage = 40 leads ; l'écran enchaîne (`restants`).
    if ($method === 'POST' && $path === '/meta/attente') {
        @set_time_limit(260);
        try { $r = meta_traiter_attente(); } catch (Throwable $e) { $r = ['ok' => false, 'error' => $e->getMessage()]; }
        if (!empty($r['ok']) && (int) ($r['crees'] ?? 0) > 0) audit_log('meta_attente', 'lead', 'formulaire validé', ['crees' => (int) $r['crees']]);
        out($r + ['accuse' => meta_cron_ouvert() !== null]);
    }
    // Formulaires de la Page (lus chez Meta) avec leur langue et leur
    // emplacement (écran Leads) : ouvert à tout compte connecté.
    if ($method === 'GET' && $path === '/meta/forms') {
        out(meta_forms_liste());
    }
    // Journal des leads reçus (table de l'API franchise, même base) : la liste
    // de l'écran Leads. Les 200 plus récents à la date AFFICHÉE (rempli le,
    // sinon reçu le) : trié à la réception, un import de 90 jours poussait
    // les leads d'hier hors de la fenêtre.
    if ($method === 'GET' && $path === '/leads/reponses') {
        out(['leads' => leads_reponses()]);
    }
    if ($method === 'GET' && $path === '/meta/journal') {
        // SELECT * : « phone » et « reponses » sont venues après coup (l'API
        // franchise les ajoute d'elle-même) — une base plus ancienne
        // s'affiche quand même, sans elles.
        try {
            $rows = db()->query('SELECT * FROM fl_meta_leads ORDER BY COALESCE(created_time, received_at) DESC, received_at DESC LIMIT 200')->fetchAll();
        } catch (Throwable $e) { $rows = []; }
        // Leads dont les réponses n'ont jamais été gardées (arrivés avant) :
        // l'écran propose de les récupérer.
        $sansReponses = meta_a_relire();
        // La fiche CRM de chaque lead, trouvée par e-mail : son emplacement à
        // l'écran, et le clic qui l'ouvre. Plusieurs fiches pour une adresse :
        // la première OUVERTE (ni arrêtée ni auto-archivée), sinon la première
        // — la même règle que l'écran, sinon la ligne montrerait une fiche et
        // le clic en ouvrirait une autre. SELECT * : une base sans
        // auto_archived ou opp_id se lit quand même ; en erreur, journal sans
        // fiches plutôt que pas de journal.
        $fiches = [];
        $emails = array_values(array_unique(array_filter(array_map(fn ($r) => strtolower(trim((string) ($r['email'] ?? ''))), $rows))));
        if ($emails) {
            try {
                $st = db()->prepare('SELECT * FROM crm_candidates WHERE LOWER(TRIM(email)) IN (' . implode(',', array_fill(0, count($emails), '?')) . ') ORDER BY position ASC, id ASC');
                $st->execute($emails);
                foreach ($st->fetchAll() as $c) {
                    $em = strtolower(trim((string) ($c['email'] ?? '')));
                    $ferme = (int) ($c['closed'] ?? 0) === 1 || (int) ($c['auto_archived'] ?? 0) === 1;
                    if (isset($fiches[$em]) && (!$fiches[$em]['closed'] || $ferme)) continue;
                    $fiches[$em] = [
                        'name' => (string) ($c['name'] ?? ''), 'zone' => (string) ($c['zone'] ?? ''),
                        'oppId' => isset($c['opp_id']) && $c['opp_id'] !== null ? (int) $c['opp_id'] : null,
                        'closed' => $ferme,
                    ];
                }
            } catch (Throwable $e) { $fiches = []; }
        }
        out(['leads' => array_map(fn ($r) => [
            'id' => (string) $r['leadgen_id'], 'status' => (string) $r['status'], 'via' => (string) $r['via'],
            'formId' => (string) ($r['form_id'] ?? ''),
            'form' => (string) ($r['form_name'] ?? ''), 'campaign' => (string) ($r['campaign_name'] ?? ''), 'ad' => (string) ($r['ad_name'] ?? ''),
            'platform' => (string) ($r['platform'] ?? ''), 'name' => (string) ($r['name'] ?? ''), 'email' => (string) ($r['email'] ?? ''),
            // Un lead « sans_email » n'a pas de fiche : le numéro est alors le
            // seul moyen de le rappeler.
            'phone' => (string) ($r['phone'] ?? ''),
            'error' => (string) ($r['error'] ?? ''), 'createdTime' => (string) ($r['created_time'] ?? ''), 'receivedAt' => (string) $r['received_at'],
            'fiche' => $fiches[strtolower(trim((string) ($r['email'] ?? '')))] ?? null,
            // Toutes ses réponses (null = jamais gardées, à récupérer).
            'reponses' => isset($r['reponses']) && $r['reponses'] !== null ? (array) (json_decode((string) $r['reponses'], true) ?: []) : null,
        ], $rows), 'sansReponses' => $sansReponses]);
    }
    /*
     * Un lead relu chez Meta, pour le formulaire « Nouveau candidat » de
     * l'écran Leads : ses coordonnées (même lecture que l'arrivée du lead,
     * meta_lead_coord) et TOUTES ses réponses. C'est le seul endroit où se
     * retrouvent les réponses d'un lead « sans e-mail » (pas de fiche, donc pas
     * de note) — et l'adresse d'un formulaire qui la demandait par une question
     * à lui. Ouvert à tout compte connecté, comme le reste du bloc Meta.
     */
    if ($method === 'GET' && $path === '/meta/lead') {
        $id = preg_replace('/[^0-9]/', '', (string) ($_GET['id'] ?? ''));
        if ($id === '') out(['ok' => false, 'error' => 'Lead inconnu.'], 400);
        // Effacé à la demande de la personne (RGPD) : on ne va pas relire chez
        // Meta ce que le CRM a promis d'oublier.
        try {
            $st = db()->prepare('SELECT status FROM fl_meta_leads WHERE leadgen_id = ?');
            $st->execute([$id]);
            if ((string) $st->fetchColumn() === 'efface') out(['ok' => false, 'error' => 'Lead effacé à la demande de la personne (RGPD).']);
        } catch (Throwable $e) { /* journal absent : la lecture chez Meta décide */ }
        $jeton = trim((string) setting('meta_page_token'));
        if ($jeton === '') out(['ok' => false, 'error' => 'Jeton de la Page absent (Paramètres → Intégrations → Facebook).']);
        $r = meta_graph('GET', $id, ['fields' => 'created_time,field_data,custom_disclaimer_responses'], $jeton);
        if (!$r['ok']) out(['ok' => false, 'error' => mb_substr((string) $r['error'], 0, 400)]);
        [$flat] = meta_lead_fields((array) ($r['data']['field_data'] ?? []));
        out(['ok' => true, 'coord' => meta_lead_coord($flat), 'reponses' => meta_lead_reponses((array) $r['data'])]);
    }
    /*
     * Le journal suit la fiche quand son adresse vient d'ailleurs que de Meta :
     * lead « sans e-mail » devenu candidat par le formulaire de l'écran Leads
     * (il quitte « À rappeler »), adresse corrigée sur la fiche (la ligne la
     * retrouve encore). Jamais sur une ligne effacée (RGPD).
     */
    if ($method === 'POST' && $path === '/meta/journal/lier') {
        $b = body();
        $id = preg_replace('/[^0-9]/', '', (string) ($b['leadId'] ?? ''));
        $email = strtolower(trim((string) ($b['email'] ?? '')));
        if ($id === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) out(['ok' => false, 'error' => 'Lead ou adresse invalide.'], 400);
        try {
            // `error` AVANT `status` : MySQL évalue les affectations dans
            // l'ordre, la seconde lirait le statut déjà changé.
            $st = db()->prepare("UPDATE fl_meta_leads
                                    SET email = ?,
                                        error = IF(status = 'sans_email', NULL, error),
                                        status = IF(status = 'sans_email', 'ok', status)
                                  WHERE leadgen_id = ? AND status <> 'efface'");
            $st->execute([mb_substr($email, 0, 190), $id]);
            out(['ok' => true, 'lie' => $st->rowCount() > 0]);
        } catch (Throwable $e) {
            error_log('meta journal lier: ' . $e->getMessage());
            out(['ok' => false, 'error' => 'Journal illisible (base de données).'], 500);
        }
    }
    /* Sonde Meta : GET = le dernier passage (un nouveau s'il date de plus de
       15 minutes), POST = un passage tout de suite (« ↻ Sonder maintenant »). */
    if (($method === 'GET' || $method === 'POST') && $path === '/meta/sonde') {
        if (trim((string) setting('meta_app_id')) === '') out(['etat' => 'non_configure', 'historique' => []]);
        $sd = json_decode((string) setting('meta_sonde'), true);
        $vieux = !is_array($sd) || time() - (strtotime((string) ($sd['at'] ?? '')) ?: 0) >= 900;
        if ($method === 'POST' || $vieux) out(meta_sonde_passer());
        out($sd + ['historique' => json_decode((string) setting('meta_sonde_hist'), true) ?: []]);
    }
    if ($method === 'POST' && $path === '/translate/lot') {
        $b = body();
        $lang = tr_lang($b['lang'] ?? 'fr');
        $textes = array_values(array_map('strval', array_slice((array) ($b['textes'] ?? []), 0, 60)));
        $contexte = ($b['contexte'] ?? '') === 'dossier'
            ? "libellés d'un dossier d'implantation d'un point de vente de boulangerie-pâtisserie (réseau de franchise belge L'Atelier By), destiné à une banque : postes d'investissement, équipements de laboratoire et de magasin, rubriques d'un compte de résultat, corps de métier, légendes de photos."
            // Questionnaire : le contexte de la page que lit le candidat.
            : tr_contexte((string) ($b['contexte'] ?? ''));
        $out = []; $aFaire = [];
        foreach ($textes as $i => $t) {
            if ($lang === 'fr' || trim($t) === '') { $out[$i] = $t; continue; }
            $r = tr_lookup(db(), $t, $lang);
            if ($r) $out[$i] = (string) $r['txt']; else $aFaire[$i] = $t;
        }
        $ia = false;
        if ($aFaire) {
            $res = tr_ai_lot(db(), array_values($aFaire), $lang, $contexte);
            $k = 0;
            foreach ($aFaire as $i => $t) { $v = $res[$k++] ?? null; $out[$i] = $v ?? $t; if ($v !== null) $ia = true; }
        }
        ksort($out);
        $manquants = 0;
        foreach ($textes as $i => $t) if ($lang !== 'fr' && trim($t) !== '' && !tr_available(db(), $t, $lang)) $manquants++;
        out(['textes' => array_values($out), 'ok' => $manquants === 0, 'manquants' => $manquants, 'ia' => $ia, 'aiConfigured' => (bool) ai_key()]);
    }
    if ($method === 'POST' && $path === '/translations/lire') {
        $b = body();
        $lang = tr_lang($b['lang'] ?? 'nl');
        $lignes = [];
        foreach (array_slice((array) ($b['textes'] ?? []), 0, 40) as $t) {
            $t = (string) $t;
            $r = trim($t) === '' ? null : tr_lookup(db(), $t, $lang);
            $lignes[] = ['fr' => $t, 'txt' => $r ? (string) $r['txt'] : '', 'origine' => $r ? (string) $r['origin'] : 'aucune'];
        }
        out(['lignes' => $lignes]);
    }
    if ($method === 'PUT' && $path === '/translations') {
        $b = body();
        $fr = (string) ($b['fr'] ?? '');
        $lang = tr_lang($b['lang'] ?? 'fr');
        if (trim($fr) === '' || $lang === 'fr') out(['error' => 'bad_request'], 422);
        $txt = (string) ($b['txt'] ?? '');
        $u = crm_current_user();
        // Une traduction relue qui perd {prenom} ou un lien enverrait un message
        // cassé à tous les candidats de cette langue : on la refuse en le disant.
        if (trim($txt) !== '' && tr_invariants($txt) !== tr_invariants($fr)) {
            out(['error' => 'invariants', 'attendus' => tr_invariants($fr), 'trouves' => tr_invariants($txt)], 422);
        }
        if (trim($txt) === '') tr_forget(db(), $fr, $lang);
        else tr_store(db(), $fr, $lang, $txt, 'manuel', mb_substr((string) ($u['name'] ?? ($u['email'] ?? '')), 0, 160));
        out(['ok' => true]);
    }
    if ($method === 'POST' && $path === '/notes/polish') {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        $text = is_array($b) ? trim((string) ($b['text'] ?? '')) : '';
        if ($text === '') out(['error' => 'empty_text'], 422);
        $key = ai_key();
        if (!$key) out(['error' => 'ai_not_configured'], 400);
        $prompt = note_polish_prompt() . "\n\nAnnotation :\n" . mb_substr($text, 0, 8000);
        $payload = json_encode([
            'model' => ai_model(), 'max_tokens' => 2000,
            'messages' => [['role' => 'user', 'content' => $prompt]],
        ], JSON_UNESCAPED_UNICODE);
        $ch = curl_init('https://api.anthropic.com/v1/messages');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_HTTPHEADER     => ['x-api-key: ' . $key, 'anthropic-version: 2023-06-01', 'content-type: application/json'],
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_TIMEOUT        => 60,
        ]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $cerr = curl_error($ch);
        curl_close($ch);
        if ($resp === false) out(['error' => 'ai_request_failed', 'detail' => $cerr], 502);
        $data = json_decode((string) $resp, true);
        if ($code >= 400) out(['error' => 'ai_error', 'status' => $code, 'detail' => $data['error']['message'] ?? mb_substr((string) $resp, 0, 300)], 502);
        if (($data['stop_reason'] ?? '') === 'refusal') out(['error' => 'ai_refusal'], 200);
        $outText = '';
        foreach (($data['content'] ?? []) as $blk) {
            if (($blk['type'] ?? '') === 'text') $outText .= $blk['text'];
        }
        $outText = trim($outText);
        if ($outText === '') out(['error' => 'ai_empty'], 502);
        out(['ok' => true, 'text' => $outText]);
    }
    if ($method === 'DELETE' && preg_match('#^/documents/(\d+)$#', $path, $m)) {
        db()->prepare('DELETE FROM crm_documents WHERE id = ?')->execute([(int) $m[1]]);
        out(['ok' => true]);
    }

    /* --- Rendez-vous (Module 5) --- */
    if ($method === 'GET' && $path === '/appointments') {
        out(['appointments' => appts_all($_GET), 'gcalConfigured' => gcal_configured()]);
    }
    if ($method === 'POST' && $path === '/appointments') {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $u = crm_current_user();
        $apptId = appt_save(null, $b, $u['name'] ?? null);
        audit_log('appointment_saved', 'appointment', (string) ($b['prospect'] ?? ''), ['title' => (string) ($b['title'] ?? ''), 'startsAt' => (string) ($b['startsAt'] ?? '')]);
        // notified : true = confirmation partie · false = échec · null = pas d'envoi demandé.
        out(['ok' => true, 'id' => $apptId, 'notified' => $GLOBALS['appt_notified'] ?? null]);
    }
    if ($method === 'PUT' && preg_match('#^/appointments/(\d+)$#', $path, $m)) {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $u = crm_current_user();
        appt_save((int) $m[1], $b, $u['name'] ?? null);
        audit_log('appointment_updated', 'appointment', (string) ($b['prospect'] ?? ''), ['id' => (int) $m[1]]);
        out(['ok' => true, 'notified' => $GLOBALS['appt_notified'] ?? null]);
    }
    /* ---- Inviter quelqu'un à un rendez-vous ----
       Le conjoint, un franchisé, un collègue : des gens qui doivent être là
       sans être le candidat. L'invitation part TOUT DE SUITE — un invité
       enregistré mais pas prévenu serait pire que pas d'invité du tout. ---- */
    if ($method === 'POST' && preg_match('#^/appointments/(\d+)/invite$#', $path, $m)) {
        ensure_appt_meeting_schema();
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $nom = mb_substr(trim((string) ($b['name'] ?? '')), 0, 160);
        $mail = strtolower(trim((string) ($b['email'] ?? '')));
        if (!filter_var($mail, FILTER_VALIDATE_EMAIL)) out(['error' => 'email_invalide', 'message' => "Indiquez une adresse e-mail valide."], 422);
        $st = db()->prepare('SELECT * FROM crm_appointments WHERE id = ? LIMIT 1');
        $st->execute([(int) $m[1]]);
        $row = $st->fetch();
        if (!$row) out(['error' => 'not_found'], 404);

        $invites = appt_guests_read($row['guests'] ?? null);
        foreach ($invites as $g) {
            if ($g['email'] === $mail) out(['error' => 'deja_invite', 'message' => "{$g['email']} est déjà invité à ce rendez-vous."], 409);
        }

        // On envoie AVANT d'enregistrer : si le message ne part pas, la liste
        // ne doit pas prétendre que quelqu'un est convié.
        $quand = '';
        try {
            $d = new DateTime((string) $row['starts_at'], new DateTimeZone('Europe/Brussels'));
            $jours = ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'];
            $mois = ['', 'janvier', 'février', 'mars', 'avril', 'mai', 'juin', 'juillet', 'août', 'septembre', 'octobre', 'novembre', 'décembre'];
            $quand = $jours[(int) $d->format('w')] . ' ' . $d->format('j') . ' ' . $mois[(int) $d->format('n')] . ' ' . $d->format('Y') . ' à ' . $d->format('H\hi');
        } catch (Throwable $e) { $quand = (string) $row['starts_at']; }

        $corps = ($nom !== '' ? "Bonjour $nom,\n\n" : "Bonjour,\n\n")
            . "Vous êtes convié(e) à un rendez-vous :\n\n"
            . "· Quand : $quand\n"
            . '· Type : ' . appt_type_label($row['appt_type'] ?? null) . "\n"
            . ($row['prospect'] ? "· Avec : {$row['prospect']}\n" : '')
            . ($row['location'] ? "· Où : {$row['location']}\n" : '')
            . ($row['meet_url'] ? "· Lien : {$row['meet_url']}\n" : '')
            . "\nSi ce créneau ne vous convient pas, répondez à ce message.\n\n"
            . "L'Atelier By — recrutement franchisés";
        $err = null;
        if (!smtp_configured()) out(['error' => 'smtp', 'message' => "L'invitation n'a pas pu partir : la messagerie n'est pas configurée."], 400);
        // Le .ics permet d'ajouter le rendez-vous à son agenda d'un clic. Son
        // absence ne doit pas empêcher l'invitation : si la génération échoue
        // (date illisible), on envoie le message sans la pièce jointe plutôt
        // que rien du tout.
        $ics = appt_ics($row, trim((string) (setting('smtp_from') ?: 'franchise@atelierby.be')), $mail);
        $pj = $ics !== '' ? [['filename' => 'rendez-vous.ics', 'mime' => 'text/calendar; method=REQUEST; charset=utf-8', 'data' => $ics]] : [];
        if (!smtp_send($mail, 'Invitation — ' . (string) $row['title'] . ' · ' . $quand, $corps, $err, $pj, mail_html_for($corps))) {
            out(['error' => 'envoi', 'message' => "L'invitation n'a pas pu être envoyée à $mail."], 400);
        }

        $invites[] = ['name' => $nom, 'email' => $mail, 'invitedAt' => date('Y-m-d H:i:s')];
        db()->prepare('UPDATE crm_appointments SET guests = ? WHERE id = ?')
            ->execute([json_encode($invites, JSON_UNESCAPED_UNICODE), (int) $m[1]]);
        audit_log('appointment_guest_invited', 'appointment', (string) $m[1], ['email' => $mail]);
        out(['ok' => true, 'guests' => $invites]);
    }

    if ($method === 'DELETE' && preg_match('#^/appointments/(\d+)/invite$#', $path, $m)) {
        ensure_appt_meeting_schema();
        $mail = strtolower(trim((string) ($_GET['email'] ?? '')));
        $st = db()->prepare('SELECT guests FROM crm_appointments WHERE id = ? LIMIT 1');
        $st->execute([(int) $m[1]]);
        $row = $st->fetch();
        if (!$row) out(['error' => 'not_found'], 404);
        // On retire de la liste sans prévenir personne : décommander est un
        // geste qui se fait de vive voix, pas par un message automatique.
        $reste = array_values(array_filter(appt_guests_read($row['guests'] ?? null), fn ($g) => $g['email'] !== $mail));
        db()->prepare('UPDATE crm_appointments SET guests = ? WHERE id = ?')
            ->execute([json_encode($reste, JSON_UNESCAPED_UNICODE), (int) $m[1]]);
        out(['ok' => true, 'guests' => $reste]);
    }

    if ($method === 'DELETE' && preg_match('#^/appointments/(\d+)$#', $path, $m)) {
        $r = db()->query('SELECT * FROM crm_appointments WHERE id = ' . (int) $m[1])->fetch() ?: [];
        if (!empty($r['gcal_event_id'])) gcal_delete((string) $r['gcal_event_id']);
        $cal2 = setting('google_calendar_id_2');
        if ($cal2 && !empty($r['gcal_event_id_2'])) { try { gcal_delete((string) $r['gcal_event_id_2'], (string) $cal2); } catch (Throwable $e) {} }
        // Supprimer = retirer de l'agenda, sans écrire au candidat : c'est la
        // case « prévenir » du formulaire (statut « Annulé ») qui en décide.
        // ?notify=1 garde l'ancien comportement pour un appelant qui le demande.
        if ($r && ($_GET['notify'] ?? '') === '1') { try { $r['status'] = 'annule'; appt_notify_candidate($r); } catch (Throwable $e) {} }
        db()->prepare('DELETE FROM crm_appointments WHERE id = ?')->execute([(int) $m[1]]);
        out(['ok' => true]);
    }

    /* --- Messagerie (Module 6) --- */
    // Les pièces jointes que porterait l'e-mail d'étape, telles que l'envoi les
    // calculerait. Métadonnées seulement : c'est un aperçu, pas un envoi.
    /* --- Newsletter : un même message HTML à plusieurs candidats. --- */
    /* ---- Modèles de message (e-mail et SMS) ---- */
    if ($method === 'GET' && $path === '/msg-templates') {
        ensure_msg_templates_schema();
        try {
            try { $rows = db()->query('SELECT * FROM crm_msg_templates ORDER BY canal, used_at IS NULL, used_at DESC, uses DESC, name')->fetchAll(); }
            catch (Throwable $e) { $rows = db()->query('SELECT * FROM crm_msg_templates ORDER BY canal, name')->fetchAll(); }
            out(['templates' => array_map('msg_template_row', $rows)]);
        } catch (Throwable $e) { out(['templates' => []]); }
    }

    if ($method === 'POST' && $path === '/msg-templates') {
        ensure_msg_templates_schema();
        $b = body();
        $canal = strtolower(trim((string) ($b['canal'] ?? 'email'))) === 'sms' ? 'sms' : 'email';
        $name  = trim((string) ($b['name'] ?? ''));
        $bodyT = (string) ($b['body'] ?? '');
        if ($name === '' || trim($bodyT) === '') out(['error' => 'empty', 'message' => 'Un nom et un texte sont requis.'], 422);
        $subject = $canal === 'email' ? mb_substr(trim((string) ($b['subject'] ?? '')), 0, 255) : '';
        $u = (string) (crm_current_user()['name'] ?? '');
        try {
            // Même nom sur le même canal = on remplace. Enregistrer deux fois
            // « Annonce d'ouverture » doit corriger le modèle, pas en créer un
            // second que personne ne saura distinguer dans la liste.
            $st = db()->prepare('SELECT id FROM crm_msg_templates WHERE canal = ? AND name = ? LIMIT 1');
            $st->execute([$canal, $name]);
            $id = (int) ($st->fetchColumn() ?: 0);
            if ($id > 0) {
                db()->prepare('UPDATE crm_msg_templates SET subject = ?, body = ?, created_by = ? WHERE id = ?')
                    ->execute([$subject, $bodyT, $u, $id]);
            } else {
                db()->prepare('INSERT INTO crm_msg_templates (canal, name, subject, body, created_by) VALUES (?,?,?,?,?)')
                    ->execute([$canal, mb_substr($name, 0, 160), $subject, $bodyT, $u]);
                $id = (int) db()->lastInsertId();
            }
            audit_log('msg_template_saved', 'template', $name, ['canal' => $canal, 'id' => $id]);
            $st = db()->prepare('SELECT * FROM crm_msg_templates WHERE id = ?');
            $st->execute([$id]);
            $row = $st->fetch();
            out(['ok' => true, 'template' => $row ? msg_template_row($row) : null]);
        } catch (Throwable $e) { out(['error' => 'save_failed', 'message' => "Le modèle n'a pas pu être enregistré."], 500); }
    }

    // Les SMS reçus d'un candidat sont lus (fiche ouverte, réponse envoyée) :
    // il quitte « À traiter ».
    if ($method === 'POST' && $path === '/sms/lu') {
        $b = body();
        $nom = trim((string) ($b['candidate'] ?? ''));
        if ($nom === '') out(['error' => 'candidate_required'], 422);
        $st = db()->prepare("UPDATE crm_messages SET read_at = NOW() WHERE prospect = ? AND direction = 'entrant' AND channel = 'sms' AND read_at IS NULL");
        $st->execute([$nom]);
        out(['ok' => true, 'lus' => $st->rowCount()]);
    }

    // Un modèle vient de servir : il remonte en tête de la liste.
    if ($method === 'POST' && preg_match('#^/msg-templates/(\d+)/utilise$#', $path, $m)) {
        ensure_msg_templates_schema();
        try { db()->prepare('UPDATE crm_msg_templates SET uses = uses + 1, used_at = NOW() WHERE id = ?')->execute([(int) $m[1]]); }
        catch (Throwable $e) { /* colonnes absentes : l'ordre reste alphabétique */ }
        out(['ok' => true]);
    }

    if ($method === 'DELETE' && preg_match('#^/msg-templates/(\d+)$#', $path, $m)) {
        ensure_msg_templates_schema();
        try {
            db()->prepare('DELETE FROM crm_msg_templates WHERE id = ?')->execute([(int) $m[1]]);
            audit_log('msg_template_deleted', 'template', $m[1], []);
            out(['ok' => true]);
        } catch (Throwable $e) { out(['error' => 'delete_failed'], 500); }
    }

    /* ---- Diffusion SMS : informer tous les candidats d'un emplacement ----
     * L'appelant envoie des NOMS de candidats, pas des numéros : le numéro se
     * lit sur la fiche, comme pour l'envoi unitaire. Un consultant qui colle
     * une liste de numéros écrirait à des gens dont le CRM ne garde aucune
     * trace — or chaque envoi doit se retrouver dans le fil du candidat. */
    if ($method === 'POST' && $path === '/sms-broadcast') {
        if (!sms_configured()) out(['error' => 'sms_not_configured', 'message' => "Configurez le SMS (Paramètres → SMS) avant d'envoyer."], 400);
        $b = body();
        $texte = trim((string) ($b['text'] ?? ''));
        $noms  = is_array($b['to'] ?? null) ? $b['to'] : [];
        if ($texte === '') out(['error' => 'empty', 'message' => 'Le texte du SMS est requis.'], 422);
        $noms = array_values(array_unique(array_filter(array_map(fn($n) => trim((string) $n), $noms))));
        if (!$noms) out(['error' => 'no_recipient', 'message' => 'Aucun destinataire dans la sélection.'], 422);
        // Même plafond que la lettre : au-delà, c'est un outil de diffusion
        // qu'il faut, et un envoi qui traîne finit par expirer à mi-course.
        if (count($noms) > 300) out(['error' => 'too_many', 'message' => 'Sélection trop large (' . count($noms) . '). Envoyez par lots de 300 au maximum.'], 422);

        $fiches = [];
        try {
            $in = implode(',', array_fill(0, count($noms), '?'));
            ensure_crm_marketing_schema();
            $st = db()->prepare("SELECT name, phone, zone, lang FROM crm_candidates WHERE name IN ($in)");
            $st->execute($noms);
            foreach ($st->fetchAll() as $r) $fiches[(string) $r['name']] = $r;
        } catch (Throwable $e) { out(['error' => 'read_failed', 'message' => 'Fiches illisibles.'], 500); }

        $u = (string) (crm_current_user()['name'] ?? '');
        $envoyes = 0; $echecs = []; $sansNum = []; $nonTraduits = [];
        // Chaque candidat reçoit le SMS dans SA langue. Le texte (écrit en
        // français) est traduit UNE fois par langue ; s'il ne peut pas l'être,
        // ces candidats-là ne reçoivent rien et sont NOMMÉS dans le retour —
        // pas de français envoyé en silence à un néerlandophone.
        $parLangue = ['fr' => $texte];
        foreach ($noms as $nom) {
            $f = $fiches[$nom] ?? null;
            $num = $f ? sms_e164((string) ($f['phone'] ?? '')) : '';
            // Sans numéro exploitable, le candidat est NOMMÉ dans le retour :
            // une diffusion qui laisse des gens de côté en silence est pire
            // qu'une diffusion qui échoue franchement.
            if ($num === '') { $sansNum[] = $nom; continue; }
            $lg = tr_lang($f['lang'] ?? 'fr');
            if (!array_key_exists($lg, $parLangue)) {
                $tx = tr_text(db(), $texte, $lg);
                $parLangue[$lg] = tr_available(db(), $texte, $lg) ? $tx : null;
            }
            if ($parLangue[$lg] === null) { $nonTraduits[] = $nom; continue; }
            $prenom = (preg_split('/\s+/', trim($nom))[0] ?? '');
            $t = strtr($parLangue[$lg], ['{prenom}' => $prenom, '{nom}' => $nom, '{lieu}' => (string) ($f['zone'] ?? ''), '{ville}' => lieu_ville((string) ($f['zone'] ?? ''))]);
            $r = sms_api_send($num, $t, false, true);
            if ($r['ok']) {
                $envoyes++;
                $ligne = msg_create([
                    'prospect' => $nom, 'direction' => 'sortant', 'channel' => 'note',
                    'subject' => 'SMS envoyé au ' . $num, 'body' => $t, 'tags' => ['SMS', 'Diffusion'],
                ], $u);
                sms_suivi_poser(db(), (int) ($ligne['id'] ?? 0), $r);
            } else {
                $echecs[] = ['name' => $nom, 'error' => (string) ($r['error'] ?? 'échec SMSAPI')];
            }
        }
        audit_log('sms_broadcast', 'sms', mb_substr($texte, 0, 60), [
            'destinataires' => count($noms), 'envoyes' => $envoyes,
            'echecs' => count($echecs), 'sans_numero' => count($sansNum),
        ]);
        out(['ok' => true, 'sent' => $envoyes, 'failed' => count($echecs),
             'errors' => array_slice($echecs, 0, 20), 'noPhone' => array_slice($sansNum, 0, 50),
             'untranslated' => array_slice($nonTraduits, 0, 50)]);
    }

    /* ==================== NEWSLETTERS (lib/newsletters.php) ====================
     * Types (récurrence, public, structure) · calendrier déduit · éditions
     * (blocs) · aperçu dans la langue · test · envoi par lots · Cockpit. */
    if (strpos($path, '/nl/') === 0 || $path === '/cockpit/magasins') nl_schema();
    if ($method === 'GET' && $path === '/nl/types') {
        $types = array_map('nl_type_json', db()->query('SELECT * FROM crm_nl_types ORDER BY actif DESC, position, id')->fetchAll());
        $nb = [];
        foreach (db()->query("SELECT type_id, COUNT(*) n, SUM(statut = 'envoyee') e, MAX(envoyee_le) d FROM crm_nl_editions GROUP BY type_id")->fetchAll() as $r) {
            $nb[(int) $r['type_id']] = ['editions' => (int) $r['n'], 'envoyees' => (int) $r['e'], 'derniere' => (string) ($r['d'] ?? '')];
        }
        foreach ($types as &$t) $t += $nb[$t['id']] ?? ['editions' => 0, 'envoyees' => 0, 'derniere' => ''];
        unset($t);
        out(['types' => $types, 'aPreparer' => nl_a_preparer(),
             'reglages' => ['cockpitApi' => (string) setting('cockpit_api'), 'cockpitDefaut' => NL_COCKPIT_DEFAUT]]);
    }
    if ($method === 'POST' && $path === '/nl/types') {
        $b = body();
        $nom = mb_substr(trim((string) ($b['nom'] ?? '')), 0, 160);
        if ($nom === '') out(['error' => 'nom', 'message' => 'Donnez un nom au type.'], 422);
        $pos = (int) db()->query('SELECT COALESCE(MAX(position), -1) + 1 FROM crm_nl_types')->fetchColumn();
        $blocs = isset($b['blocs']) ? nl_blocs_propres($b['blocs'])
            : nl_blocs_propres([['type' => 'titre', 'texte' => $nom], ['type' => 'texte', 'texte' => "Bonjour {prenom},\n\n"]]);
        db()->prepare('INSERT INTO crm_nl_types (nom, icone, recurrence, pour, objet, blocs, position) VALUES (?,?,?,?,?,?,?)')
            ->execute([$nom, mb_substr(trim((string) ($b['icone'] ?? '✉️')), 0, 8), json_encode(nl_recurrence_propre($b['recurrence'] ?? null)),
                json_encode(nl_pour_propre($b['pour'] ?? null)), mb_substr(trim((string) ($b['objet'] ?? $nom)), 0, 255),
                json_encode($blocs, JSON_UNESCAPED_UNICODE), $pos]);
        $st = db()->prepare('SELECT * FROM crm_nl_types WHERE id = ?');
        $st->execute([(int) db()->lastInsertId()]);
        audit_log('newsletter_type_create', 'newsletter', $nom);
        out(['ok' => true, 'type' => nl_type_json($st->fetch())]);
    }
    if ($method === 'POST' && $path === '/nl/types/ordre') {
        $ids = array_values(array_filter(array_map('intval', (array) (body()['ids'] ?? [])), static fn($i) => $i > 0));
        foreach ($ids as $i => $id) db()->prepare('UPDATE crm_nl_types SET position = ? WHERE id = ?')->execute([$i, $id]);
        out(['ok' => true]);
    }
    if (($method === 'PUT' || $method === 'DELETE') && preg_match('#^/nl/types/(\d+)$#', $path, $m)) {
        $st = db()->prepare('SELECT * FROM crm_nl_types WHERE id = ?');
        $st->execute([(int) $m[1]]);
        $t = $st->fetch();
        if (!$t) out(['error' => 'not_found'], 404);
        if ($method === 'DELETE') {
            // Un type qui a des éditions est ARCHIVÉ (elles restent lisibles), sinon supprimé.
            $n = db()->prepare('SELECT COUNT(*) FROM crm_nl_editions WHERE type_id = ?');
            $n->execute([(int) $t['id']]);
            if ((int) $n->fetchColumn() > 0) {
                db()->prepare('UPDATE crm_nl_types SET actif = 0, updated_at = NOW() WHERE id = ?')->execute([(int) $t['id']]);
                audit_log('newsletter_type_archive', 'newsletter', (string) $t['nom']);
                out(['ok' => true, 'archive' => true]);
            }
            db()->prepare('DELETE FROM crm_nl_types WHERE id = ?')->execute([(int) $t['id']]);
            audit_log('newsletter_type_delete', 'newsletter', (string) $t['nom']);
            out(['ok' => true, 'archive' => false]);
        }
        $b = body();
        $set = []; $val = [];
        if (array_key_exists('nom', $b)) {
            $nom = mb_substr(trim((string) $b['nom']), 0, 160);
            if ($nom === '') out(['error' => 'nom', 'message' => 'Donnez un nom au type.'], 422);
            $set[] = 'nom = ?'; $val[] = $nom;
        }
        if (array_key_exists('icone', $b)) { $set[] = 'icone = ?'; $val[] = mb_substr(trim((string) $b['icone']), 0, 8); }
        if (array_key_exists('recurrence', $b)) { $set[] = 'recurrence = ?'; $val[] = json_encode(nl_recurrence_propre($b['recurrence'])); }
        if (array_key_exists('pour', $b)) { $set[] = 'pour = ?'; $val[] = json_encode(nl_pour_propre($b['pour'])); }
        if (array_key_exists('objet', $b)) { $set[] = 'objet = ?'; $val[] = mb_substr(trim((string) $b['objet']), 0, 255); }
        if (array_key_exists('blocs', $b)) { $set[] = 'blocs = ?'; $val[] = json_encode(nl_blocs_propres($b['blocs']), JSON_UNESCAPED_UNICODE); }
        if (array_key_exists('actif', $b)) { $set[] = 'actif = ?'; $val[] = !empty($b['actif']) ? 1 : 0; }
        if ($set) {
            $val[] = (int) $t['id'];
            db()->prepare('UPDATE crm_nl_types SET ' . implode(', ', $set) . ', updated_at = NOW() WHERE id = ?')->execute($val);
        }
        $st->execute([(int) $t['id']]);
        out(['ok' => true, 'type' => nl_type_json($st->fetch())]);
    }
    if ($method === 'GET' && $path === '/nl/calendrier') {
        $annee = max(2020, min(2100, (int) ($_GET['annee'] ?? date('Y'))));
        out(['annee' => $annee, 'occurrences' => nl_occurrences($annee), 'aPreparer' => nl_a_preparer()]);
    }
    /* Liste de diffusion : le choix de l'équipe pour une ou plusieurs adresses
     * (toutes les fiches qui portent l'adresse). '' = reçoit, 'non' = ne
     * reçoit pas, 'retire' = retiré de la liste. Un désabonné reste désabonné. */
    if ($method === 'POST' && $path === '/nl/liste') {
        ensure_crm_marketing_schema();
        $b = body();
        $choix = (string) ($b['choix'] ?? '');
        if (!in_array($choix, ['', 'non', 'retire'], true)) out(['error' => 'choix'], 422);
        $adrs = [];
        foreach ((array) ($b['emails'] ?? []) as $a) { $a = strtolower(trim((string) $a)); if ($a !== '' && filter_var($a, FILTER_VALIDATE_EMAIL)) $adrs[$a] = true; }
        $adrs = array_slice(array_keys($adrs), 0, 2000);
        if (!$adrs) out(['ok' => true, 'n' => 0]);
        $n = 0;
        foreach (array_chunk($adrs, 300) as $lot) {
            $st = db()->prepare('UPDATE crm_candidates SET nl_choix = ? WHERE LOWER(TRIM(email)) IN (' . implode(',', array_fill(0, count($lot), '?')) . ')');
            $st->execute([$choix === '' ? null : $choix, ...$lot]);
            $n += $st->rowCount();
        }
        // Colonne serveur seule : un onglet ouvert ne peut pas l'écraser, il doit seulement la relire.
        if ($n) db()->exec("INSERT INTO crm_settings (skey, svalue) VALUES ('state_seen', '1') ON DUPLICATE KEY UPDATE svalue = CAST(svalue AS UNSIGNED) + 1");
        audit_log('nl_liste', 'candidate', count($adrs) . ' adresse(s) → ' . ($choix === '' ? 'reçoit' : ($choix === 'non' ? 'ne reçoit pas' : 'retiré de la liste')), null);
        out(['ok' => true, 'n' => $n]);
    }
    if ($method === 'GET' && $path === '/nl/editions') {
        $rows = db()->query('SELECT * FROM crm_nl_editions ORDER BY COALESCE(envoyee_le, date_prevue) DESC, id DESC LIMIT 300')->fetchAll();
        out(['editions' => array_map('nl_edition_json', $rows)]);
    }
    if ($method === 'POST' && $path === '/nl/editions') {
        $b = body();
        $st = db()->prepare('SELECT * FROM crm_nl_types WHERE id = ?');
        $st->execute([(int) ($b['typeId'] ?? 0)]);
        $t = $st->fetch();
        if (!$t) out(['error' => 'not_found', 'message' => 'Type de newsletter introuvable.'], 404);
        $cle = trim((string) ($b['cle'] ?? ''));
        if ($cle === '' || $cle === 'libre') $cle = 'libre:' . date('YmdHis');
        if (!preg_match('/^[A-Za-z0-9:_-]{1,80}$/', $cle)) out(['error' => 'cle'], 422);
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($b['date'] ?? '')) ? (string) $b['date'] : date('Y-m-d');
        $ctx = nl_contexte_propre($b['contexte'] ?? []);
        $titre = mb_substr(trim((string) ($b['titre'] ?? '')), 0, 190);
        if ($titre === '') $titre = (string) $t['nom'] . (str_starts_with($cle, 'libre:') ? ' — ' . date('d/m/Y', strtotime($date)) : '');
        // Le magasin de l'événement se pose sur les blocs de chiffres encore
        // sans magasin (il reste modifiable : « tous les magasins » compris).
        $blocs = nl_blocs_propres($t['blocs']);
        foreach ($blocs as &$x) { if ($x['type'] === 'chiffres' && $x['storeId'] === '' && !empty($ctx['storeId'])) $x['storeId'] = $ctx['storeId']; }
        unset($x);
        db()->prepare('INSERT IGNORE INTO crm_nl_editions (type_id, cle, titre, objet, date_prevue, blocs, contexte, created_by, updated_at) VALUES (?,?,?,?,?,?,?,?,NOW())')
            ->execute([(int) $t['id'], $cle, $titre, (string) $t['objet'], $date, json_encode($blocs, JSON_UNESCAPED_UNICODE),
                json_encode((object) $ctx, JSON_UNESCAPED_UNICODE), (string) (crm_current_user()['name'] ?? '')]);
        $st = db()->prepare('SELECT * FROM crm_nl_editions WHERE type_id = ? AND cle = ?');
        $st->execute([(int) $t['id'], $cle]);
        out(['ok' => true, 'edition' => nl_edition_json($st->fetch())]);
    }
    if (preg_match('#^/nl/editions/(\d+)(?:/(test|envoyer))?$#', $path, $m)) {
        $st = db()->prepare('SELECT * FROM crm_nl_editions WHERE id = ?');
        $st->execute([(int) $m[1]]);
        $ed = $st->fetch();
        if (!$ed) out(['error' => 'not_found', 'message' => 'Édition introuvable.'], 404);
        $act = $m[2] ?? '';
        if ($method === 'GET' && $act === '') out(['edition' => nl_edition_json($ed)]);
        if ($method === 'PUT' && $act === '') {
            if ($ed['statut'] === 'envoyee') out(['error' => 'envoyee', 'message' => 'Cette édition est déjà partie : elle ne se modifie plus.'], 409);
            $b = body();
            $set = []; $val = [];
            if (array_key_exists('titre', $b)) { $set[] = 'titre = ?'; $val[] = mb_substr(trim((string) $b['titre']), 0, 190); }
            if (array_key_exists('objet', $b)) { $set[] = 'objet = ?'; $val[] = mb_substr(trim((string) $b['objet']), 0, 255); }
            if (array_key_exists('blocs', $b)) { $set[] = 'blocs = ?'; $val[] = json_encode(nl_blocs_propres($b['blocs']), JSON_UNESCAPED_UNICODE); }
            if (array_key_exists('date', $b) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $b['date'])) { $set[] = 'date_prevue = ?'; $val[] = (string) $b['date']; }
            if ($set) {
                $val[] = (int) $ed['id'];
                db()->prepare('UPDATE crm_nl_editions SET ' . implode(', ', $set) . ', updated_at = NOW() WHERE id = ?')->execute($val);
            }
            $st->execute([(int) $ed['id']]);
            out(['ok' => true, 'edition' => nl_edition_json($st->fetch())]);
        }
        if ($method === 'DELETE' && $act === '') {
            if ((int) $ed['envoyes'] > 0) out(['error' => 'envoyee', 'message' => 'Des destinataires l’ont déjà reçue : elle reste dans l’historique.'], 409);
            db()->prepare('DELETE FROM crm_nl_editions WHERE id = ?')->execute([(int) $ed['id']]);
            out(['ok' => true]);
        }
        if ($method === 'POST' && $act === 'test') {
            if (!smtp_configured()) out(['error' => 'no_smtp', 'message' => "Connectez l'e-mail (Paramètres → Intégrations) avant d'envoyer."], 400);
            $u = crm_current_user();
            $to = strtolower(trim((string) ($u['email'] ?? '')));
            if (!filter_var($to, FILTER_VALIDATE_EMAIL)) out(['error' => 'email', 'message' => 'Votre compte n’a pas d’adresse e-mail.'], 422);
            $b = body();
            $x = ['id' => (int) $ed['id'], 'objet' => array_key_exists('objet', $b) ? (string) $b['objet'] : (string) $ed['objet'],
                  'blocs' => array_key_exists('blocs', $b) ? $b['blocs'] : $ed['blocs'], 'contexte' => $ed['contexte']];
            $manques = [];
            $r = nl_rendre($x, (string) ($b['lang'] ?? 'fr'), ['email' => $to, 'nom' => (string) ($u['name'] ?? ''), 'lieu' => ''], $manques, false, false);
            $err = null;
            $ok = smtp_send($to, '[Test] ' . $r['objet'], $r['texte'], $err, [], $r['html']);
            out(['ok' => $ok, 'to' => $to, 'error' => $ok ? null : ($err ?: 'échec SMTP'), 'manques' => array_keys($manques)], $ok ? 200 : 502);
        }
        if ($method === 'POST' && $act === 'envoyer') {
            if (!smtp_configured()) out(['error' => 'no_smtp', 'message' => "Connectez l'e-mail (Paramètres → Intégrations) avant d'envoyer."], 400);
            $b = body();
            $to = [];
            foreach ((array) ($b['to'] ?? []) as $a) {
                $a = strtolower(trim((string) $a));
                if ($a !== '' && filter_var($a, FILTER_VALIDATE_EMAIL)) $to[$a] = true;
            }
            $to = array_keys($to);
            if (count($to) > NL_LOT_ENVOI) out(['error' => 'lot', 'message' => 'Au plus ' . NL_LOT_ENVOI . ' adresses par lot.'], 422);
            $fin = !empty($b['fin']);
            $deja = [];
            foreach ((array) json_decode((string) ($ed['destinataires'] ?? ''), true) as $a) $deja[strtolower((string) $a)] = true;
            $fiches = [];
            if ($to) {
                $q = db()->prepare('SELECT name, email, zone, lang, nl_stop, nl_choix FROM crm_candidates WHERE LOWER(TRIM(email)) IN (' . implode(',', array_fill(0, count($to), '?')) . ') ORDER BY closed ASC, last_activity_at DESC');
                $q->execute($to);
                foreach ($q->fetchAll() as $c) { $k = strtolower(trim((string) $c['email'])); if (!isset($fiches[$k])) $fiches[$k] = $c; }
            }
            $tt = db()->prepare('SELECT nom FROM crm_nl_types WHERE id = ?');
            $tt->execute([(int) $ed['type_id']]);
            $tags = 'Newsletter,' . trim(str_replace(',', ' ', (string) ($tt->fetchColumn() ?: '')));
            $par = (string) (crm_current_user()['name'] ?? '');
            $res = ['sent' => 0, 'failed' => 0, 'errors' => [], 'untranslated' => [], 'unsubscribed' => [], 'exclus' => [], 'deja' => 0];
            foreach ($to as $a) {
                if (isset($deja[$a])) { $res['deja']++; continue; }
                $c = $fiches[$a] ?? null;
                $qui = $c ? (string) $c['name'] : $a;
                if ($c && !empty($c['nl_stop'])) { $res['unsubscribed'][] = $qui; continue; }
                // « Ne pas envoyer » / « Retiré de la liste » (liste de diffusion) : écarté et nommé.
                if ($c && in_array($c['nl_choix'] ?? '', ['non', 'retire'], true)) { $res['exclus'][] = $qui; continue; }
                $manques = [];
                $r = nl_rendre($ed, tr_lang($c['lang'] ?? 'fr'), ['email' => $a, 'nom' => (string) ($c['name'] ?? ''), 'lieu' => (string) ($c['zone'] ?? '')], $manques, true, false);
                // Pas de français en silence : sans traduction, rien ne part et le candidat est nommé.
                if ($manques) { $res['untranslated'][] = $qui; continue; }
                $err = null;
                $ok = smtp_send($a, $r['objet'], $r['texte'], $err, [], $r['html']);
                if ($ok) { $res['sent']++; $deja[$a] = true; }
                else { $res['failed']++; $res['errors'][] = ['email' => $a, 'error' => $err ?: 'échec SMTP']; }
                try {
                    db()->prepare('INSERT INTO crm_messages (prospect, direction, channel, to_addr, from_addr, subject, body, status, error, tags, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                        ->execute([$c ? (string) $c['name'] : null, 'sortant', 'email', $a, setting('smtp_from'), $r['objet'], $r['texte'],
                            $ok ? 'envoye' : 'echec', $ok ? null : ($err ?: 'échec SMTP'), $tags, $par]);
                } catch (Throwable $e) { /* la trace ne doit pas interrompre l'envoi */ }
            }
            $total = (int) $ed['envoyes'] + $res['sent'];
            db()->prepare('UPDATE crm_nl_editions SET destinataires = ?, envoyes = envoyes + ?, echecs = echecs + ?, updated_at = NOW()'
                . ($fin && $total > 0 ? ", statut = 'envoyee', envoyee_le = COALESCE(envoyee_le, NOW())" : '') . ' WHERE id = ?')
                ->execute([json_encode(array_keys($deja)), $res['sent'], $res['failed'], (int) $ed['id']]);
            if ($fin && $total > 0) audit_log('newsletter_edition_sent', 'newsletter', (string) $ed['titre'], ['envoyes' => $total, 'echecs' => (int) $ed['echecs'] + $res['failed']]);
            $st->execute([(int) $ed['id']]);
            out(['ok' => true] + $res + ['edition' => nl_edition_json($st->fetch())]);
        }
        out(['error' => 'method'], 405);
    }
    if ($method === 'POST' && $path === '/nl/apercu') {
        $b = body();
        $u = crm_current_user();
        $ctx = nl_contexte_propre($b['contexte'] ?? []);
        $manques = [];
        $x = ['objet' => (string) ($b['objet'] ?? ''), 'blocs' => $b['blocs'] ?? [], 'contexte' => $ctx];
        $r = nl_rendre($x, (string) ($b['lang'] ?? 'fr'), ['email' => (string) ($u['email'] ?? 'exemple@atelierby.be'), 'nom' => 'Marie Dupont', 'lieu' => (string) ($ctx['lieu'] ?? 'Namur')], $manques, false, true);
        out(['objet' => $r['objet'], 'html' => $r['html'], 'blocsHtml' => (object) $r['parBloc'], 'manques' => array_keys($manques), 'chiffresAbsents' => $r['chiffresAbsents'],
             'textes' => nl_textes(nl_blocs_propres($x['blocs']), $x['objet'])]);
    }
    if ($method === 'POST' && $path === '/nl/images') {
        $f = $_FILES['file'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) out(['error' => 'upload', 'message' => 'Fichier non reçu.'], 422);
        if ((int) $f['size'] > 5 * 1024 * 1024) out(['error' => 'trop_lourd', 'message' => 'Image trop lourde (5 Mo au plus).'], 422);
        $data = (string) file_get_contents((string) $f['tmp_name']);
        $mime = str_starts_with($data, "\xFF\xD8\xFF") ? 'image/jpeg' : (str_starts_with($data, "\x89PNG") ? 'image/png'
            : (str_starts_with($data, 'GIF8') ? 'image/gif' : ((substr($data, 0, 4) === 'RIFF' && substr($data, 8, 4) === 'WEBP') ? 'image/webp' : '')));
        if ($mime === '') out(['error' => 'type', 'message' => 'Image JPEG, PNG, GIF ou WebP seulement.'], 422);
        $cle = bin2hex(random_bytes(12));
        db()->prepare('INSERT INTO crm_nl_images (cle, mime, data) VALUES (?,?,?)')->execute([$cle, $mime, $data]);
        out(['ok' => true, 'url' => nl_base_publique() . '/api/nl/img/' . $cle]);
    }
    // Document d'une newsletter (bloc « 📄 Document ») : PDF seulement, reconnu
    // à sa signature ; 8 Mo au plus (il part en lien, pas en pièce jointe).
    if ($method === 'POST' && $path === '/nl/documents') {
        nl_schema();
        $f = $_FILES['file'] ?? null;
        if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) out(['error' => 'upload', 'message' => 'Fichier non reçu.'], 422);
        if ((int) $f['size'] > 8 * 1024 * 1024) out(['error' => 'trop_lourd', 'message' => 'Document trop lourd (8 Mo au plus).'], 422);
        $data = (string) file_get_contents((string) $f['tmp_name']);
        if (!str_starts_with($data, '%PDF-')) out(['error' => 'type', 'message' => 'Document PDF seulement.'], 422);
        $nom = mb_substr(trim((string) ($f['name'] ?? 'document.pdf')), 0, 190) ?: 'document.pdf';
        $cle = bin2hex(random_bytes(12));
        db()->prepare('INSERT INTO crm_nl_docs (cle, nom, mime, data) VALUES (?,?,?,?)')->execute([$cle, $nom, 'application/pdf', $data]);
        out(['ok' => true, 'cle' => $cle, 'nom' => $nom, 'url' => nl_base_publique() . '/api/nl/doc/' . $cle]);
    }
    if ($method === 'GET' && $path === '/cockpit/magasins') {
        out(nl_magasins(!empty($_GET['frais'])));
    }
    if ($method === 'PUT' && $path === '/nl/reglages') {
        $b = body();
        if (array_key_exists('cockpitApi', $b)) {
            $u = rtrim(trim((string) $b['cockpitApi']), '/');
            if ($u !== '' && !preg_match('#^https?://[^\s<>"\']+$#i', $u)) out(['error' => 'url', 'message' => 'Adresse invalide (http:// ou https://).'], 422);
            setting_put('cockpit_api', $u === NL_COCKPIT_DEFAUT ? '' : $u);
            db()->exec("DELETE FROM crm_nl_cache WHERE cle LIKE 'cockpit:%'");
        }
        out(['ok' => true, 'cockpitApi' => (string) setting('cockpit_api')] + nl_magasins(true));
    }

    if ($method === 'POST' && $path === '/newsletter') {
        $b = body();
        $subject = trim((string) ($b['subject'] ?? ''));
        $bodyTxt = (string) ($b['body'] ?? '');
        $to      = is_array($b['to'] ?? null) ? $b['to'] : [];
        if ($subject === '' || trim($bodyTxt) === '') out(['error' => 'empty', 'message' => "Objet et message sont requis."], 422);
        if (!smtp_configured()) out(['error' => 'no_smtp', 'message' => "Connectez l'e-mail (Paramètres → E-mail) avant d'envoyer."], 400);
        // Dédoublonnage : la même adresse peut apparaître sur deux fiches, et
        // recevoir deux fois la même lettre est le meilleur moyen d'être classé
        // en indésirable.
        $vus = [];
        foreach ($to as $adr) {
            $a = strtolower(trim((string) $adr));
            if ($a === '' || !filter_var($a, FILTER_VALIDATE_EMAIL)) continue;
            $vus[$a] = true;
        }
        $adrs = array_keys($vus);
        if (!$adrs) out(['error' => 'no_recipient', 'message' => 'Aucune adresse valide dans la sélection.'], 422);
        // Plafond volontaire : au-delà, c'est un outil d'emailing qu'il faut,
        // pas un CRM — et un envoi qui traîne finit par expirer à mi-course.
        if (count($adrs) > 300) out(['error' => 'too_many', 'message' => 'Sélection trop large (' . count($adrs) . '). Envoyez par lots de 300 au maximum.'], 422);

        // Nom du destinataire pour {prenom}/{nom}, depuis sa fiche.
        $noms = [];
        try {
            $in = implode(',', array_fill(0, count($adrs), '?'));
            ensure_crm_marketing_schema();
            $st = db()->prepare("SELECT email, name, zone, lang, stage_idx, closed, closure_reason FROM crm_candidates WHERE email IN ($in)");
            $st->execute($adrs);
            foreach ($st->fetchAll() as $r) $noms[strtolower((string) $r['email'])] = ['nom' => (string) $r['name'], 'lieu' => (string) ($r['zone'] ?? ''), 'lang' => tr_lang($r['lang'] ?? 'fr'), 'signe' => proj_a_signe(db(), $r)];
        } catch (Throwable $e) { /* sans nom, les variables restent vides */ }

        // Pièces jointes : les mêmes pour tout le monde, donc lues UNE fois.
        // Les relire par destinataire ferait 300 lectures disque du même PDF.
        $annexes = [];
        if (isset($b['documentIds']) && is_array($b['documentIds'])) {
            foreach (array_slice($b['documentIds'], 0, 5) as $did) {
                if (is_numeric($did)) $annexes = array_merge($annexes, single_document_attachment((int) $did));
            }
        }
        /* Fichiers du projet (« 📁 Fichiers » → « Envoyer la sélection ») : un
           PLAN — ou tout fichier réglé « après signature » — ne part QU'AUX
           candidats qui ont signé ; les autres reçoivent le reste, et sont nommés. */
        $libres = []; $verrou = []; $piecesEnv = [];
        foreach (array_slice(is_array($b['pieceKeys'] ?? null) ? $b['pieceKeys'] : [], 0, 10) as $ref) {
            $e = proj_trouver(db(), (string) $ref, proj_uploads());
            if (!$e) out(['error' => 'piece', 'message' => 'Un fichier choisi est introuvable — rechargez l’écran Fichiers.'], 422);
            $x = ['filename' => $e['nom'], 'mime' => $e['mime'], 'data' => (string) @file_get_contents((string) $e['_disque'])];
            $lock = $e['dossier'] === 'plans' || $e['visible'] === 'signature';
            if ($lock) $verrou[] = $x; else $libres[] = $x;
            $piecesEnv[] = ['ref' => $e['ref'], 'dossier' => $e['dossier'], 'visible' => $e['visible'], 'nom' => $e['nom'], 'lock' => $lock, 'parti' => false];
        }
        $annexes = array_merge($annexes, $libres);
        $poids = 0;
        foreach ($annexes as $x) $poids += strlen((string) $x['data']);
        foreach ($verrou as $x) $poids += strlen((string) $x['data']);
        if ($poids > 18 * 1024 * 1024) out(['error' => 'too_heavy', 'message' => 'Pièces jointes trop lourdes (' . round($poids / 1048576, 1) . ' Mo) — la limite est de 18 Mo. Un fichier lourd se partage plutôt par l’espace candidat (« Visible par »).'], 422);
        $sansVerrou = [];

        // Questionnaire : le lien est NOMINATIF, donc fabriqué destinataire par
        // destinataire. Un lien unique partagé à toute la liste enregistrerait
        // toutes les réponses sur la même personne.
        $formId = isset($b['formId']) && is_numeric($b['formId']) ? (int) $b['formId'] : 0;

        $envoyes = 0; $echecs = []; $nonTraduits = [];
        // Chaque destinataire reçoit la lettre dans SA langue : objet et corps
        // (écrits en français) traduits UNE fois par langue. Traduction
        // impossible : ces destinataires ne reçoivent rien et sont nommés.
        $parLangue = ['fr' => [$subject, $bodyTxt]];
        $libQuestionnaire = ['fr' => '👉 Remplir le questionnaire', 'nl' => '👉 De vragenlijst invullen', 'en' => '👉 Fill in the questionnaire'];
        foreach ($adrs as $a) {
            $nom  = (string) ($noms[$a]['nom'] ?? '');
            $lieu = (string) ($noms[$a]['lieu'] ?? '');
            $lg   = (string) ($noms[$a]['lang'] ?? 'fr');
            if (!array_key_exists($lg, $parLangue)) {
                $tr = [tr_text(db(), $subject, $lg), tr_text(db(), $bodyTxt, $lg)];
                $parLangue[$lg] = (tr_available(db(), $subject, $lg) && tr_available(db(), $bodyTxt, $lg)) ? $tr : null;
            }
            if ($parLangue[$lg] === null) { $nonTraduits[] = $nom !== '' ? $nom : $a; continue; }
            [$subjectL, $bodyL] = $parLangue[$lg];
            $prenom = $nom !== '' ? (preg_split('/\s+/', trim($nom))[0] ?? '') : '';
            $lienForm = '';
            if ($formId > 0) {
                try { $lienForm = form_mail_link($formId, $a, $nom); } catch (Throwable $e) { $lienForm = ''; }
            }
            $vars = ['{prenom}' => $prenom, '{nom}' => $nom, '{email}' => $a, '{lieu}' => $lieu, '{ville}' => lieu_ville($lieu), '{formulaire}' => $lienForm];
            $suj = strtr($subjectL, $vars);
            $corps = strtr($bodyL, $vars);
            // Modèle qui ne place pas {formulaire} : le lien rejoint le pied,
            // comme dans les e-mails d'étape.
            if ($lienForm !== '' && strpos($bodyTxt, '{formulaire}') === false) {
                $corps .= "\n\n" . $libQuestionnaire[$lg] . ' : ' . $lienForm;
            }
            $err = null;
            $signe = (bool) ($noms[$a]['signe'] ?? false);
            $pjs = $verrou && $signe ? array_merge($annexes, $verrou) : $annexes;
            if ($verrou && !$signe) $sansVerrou[] = $nom !== '' ? $nom : $a;
            $ok = smtp_send($a, $suj, $corps, $err, $pjs, mail_html_for($corps, $lg));
            if ($ok) {
                $envoyes++;
                foreach ($piecesEnv as &$pe) { if (!$pe['lock'] || $signe) $pe['parti'] = true; }
                unset($pe);
            } else $echecs[] = ['email' => $a, 'error' => $err ?: 'échec SMTP'];
            $trace = $corps;
            if ($pjs) $trace .= "\n\n📎 " . implode(' · ', array_map(fn($x) => (string) $x['filename'], $pjs));
            // Chaque envoi laisse sa trace dans le fil du candidat : une lettre
            // partie sans trace, c'est un candidat qu'on recontacte à l'aveugle.
            try {
                db()->prepare('INSERT INTO crm_messages (prospect, direction, channel, to_addr, from_addr, subject, body, status, error, tags, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                    ->execute([
                        $nom !== '' ? $nom : null, 'sortant', 'email', $a, setting('smtp_from'),
                        $suj, $trace, $ok ? 'envoye' : 'echec', $ok ? null : ($err ?: 'échec SMTP'),
                        $piecesEnv ? 'Newsletter,Fichiers du projet' : 'Newsletter', (string) (crm_current_user()['name'] ?? ''),
                    ]);
            } catch (Throwable $e) { /* la trace ne doit pas interrompre l'envoi */ }
        }
        foreach ($piecesEnv as $pe) { if ($pe['parti']) proj_marquer_envoye($pe['ref'], $pe['dossier'], $pe['visible']); }
        audit_log('newsletter_sent', 'newsletter', $subject, ['destinataires' => count($adrs), 'envoyes' => $envoyes, 'echecs' => count($echecs), 'annexes' => count($annexes), 'fichiers' => array_column($piecesEnv, 'nom'), 'formId' => $formId]);
        out(['ok' => true, 'sent' => $envoyes, 'failed' => count($echecs), 'errors' => array_slice($echecs, 0, 20), 'untranslated' => array_slice($nonTraduits, 0, 50), 'sansPlans' => array_slice($sansVerrou, 0, 50)]);
    }

    // Pourquoi un téléversement refuse : droits du dossier, colonne de secours,
    // limites PHP et MySQL. Une URL à ouvrir plutôt qu'un aller-retour de
    // captures d'écran.
    if ($method === 'GET' && $path === '/uploads/diag') {
        out(upload_diag());
    }
    // Un fichier rangé en base n'a pas d'URL sur le disque : c'est cette route
    // qui le sert. Le lien reste cliquable dans les Paramètres comme ailleurs.
    if ($method === 'GET' && preg_match('#^/(stage|template)-files/(\d+)/raw$#', $path, $m)) {
        ensure_upload_fallback_schema();
        $table = $m[1] === 'stage' ? 'crm_stage_files' : 'crm_template_files';
        $dossier = $m[1] === 'stage' ? 'stage-files' : 'template-files';
        $st = db()->prepare("SELECT name, file_path, mime, data FROM $table WHERE id = ? LIMIT 1");
        $st->execute([(int) $m[2]]);
        $r = $st->fetch();
        if (!$r) out(['error' => 'not_found'], 404);
        $data = contenu_annexe($r, $dossier);
        if ($data === '') out(['error' => 'not_found'], 404);
        header('Content-Type: ' . ((string) ($r['mime'] ?: 'application/octet-stream')));
        header('Content-Length: ' . strlen($data));
        header('Content-Disposition: inline; filename="' . str_replace('"', '', (string) $r['name']) . '"');
        echo $data;
        exit;
    }
    /* Ouvrir une pièce jointe AVANT l'envoi (client, oct. 2026 : « avant
     * l'envoi, donner la possibilité de visualiser le mail et les annexes ») :
     * par sa clé, celle que l'aperçu affiche — `sf:` annexe d'étape, `tf:`
     * annexe de modèle, `doc:` document. Le contenu est celui qui partira
     * (mêmes lecteurs que l'envoi). Un document HTML s'ouvre en bac à sable :
     * il vient d'un modèle rempli de données du candidat. */
    if ($method === 'GET' && $path === '/pieces/voir') {
        $p = piece_par_cle(trim((string) ($_GET['key'] ?? '')));
        if (!$p) out(['error' => 'not_found'], 404);
        $mime = (string) ($p['mime'] ?: 'application/octet-stream');
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . strlen((string) $p['data']));
        header("Content-Disposition: inline; filename*=UTF-8''" . rawurlencode((string) $p['filename']));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        if (stripos($mime, 'html') !== false) header('Content-Security-Policy: sandbox');
        echo $p['data'];
        exit;
    }
    /* Aperçu de l'accusé automatique (Paramètres → Étapes du parcours →
     * Dossier reçu → « 👁 Voir l'e-mail automatique ») : composé PAR L'API DE
     * LA PAGE FRANCHISE, qui l'envoie — sa fonction fl_accuse_composer, sur un
     * candidat d'exemple. Les annexes s'ouvrent ensuite par /pieces/voir. */
    if ($method === 'GET' && $path === '/accuse/apercu') {
        $lang = tr_lang((string) ($_GET['lang'] ?? 'fr'));
        // `email` : l'e-mail d'un candidat réel (envoi groupé du 1er e-mail).
        $email = mb_strtolower(trim((string) ($_GET['email'] ?? '')));
        // `moi` : signe le SMS « je viens de vous envoyer un e-mail » de l'aperçu.
        out(meta_appel_franchise('/accuse/apercu', ['lang' => $lang] + ($email !== '' ? ['email' => $email, 'moi' => sms_moi_consultant()] : [])));
    }
    // Envoi groupé du premier e-mail (« Dossier reçu ») aux dossiers qui n'ont
    // jamais rien reçu : composé ET envoyé par l'API de la page franchise, la
    // même fonction que l'accusé automatique (fl_premier_mail). Lots de 10.
    if ($method === 'POST' && $path === '/premier-mail/envoyer') {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        $emails = is_array($b) ? array_values(array_filter(array_map(fn ($e) => mb_strtolower(trim((string) $e)), (array) ($b['emails'] ?? [])), fn ($e) => $e !== '')) : [];
        if (!$emails) out(['error' => 'emails_required'], 422);
        $u = crm_current_user();
        // `sms` : la case « + SMS » (le SMS « je viens de vous envoyer un e-mail »
        // suit chaque e-mail parti, signé du prénom du consultant).
        // `renvoi` : « Renvoyer l'étape 1 » — le même e-mail à qui l'a déjà
        // reçu ; seul un envoi de moins de 24 h l'arrête (`recent`).
        $renvoi = !empty($b['renvoi']);
        $r = meta_appel_franchise('/accuse/envoyer', ['emails' => array_slice($emails, 0, 10), 'par' => (string) ($u['name'] ?? '')]
            + (!empty($b['sms']) ? ['sms' => true, 'moi' => sms_moi_consultant()] : []) + ($renvoi ? ['renvoi' => true] : []));
        $n = count(array_filter((array) ($r['resultats'] ?? []), fn ($x) => ($x['statut'] ?? '') === 'envoye'));
        if ($n > 0) audit_log($renvoi ? 'premier_mail_renvoi' : 'premier_mail_groupe', 'candidate', '', ['envoyes' => $n]);
        out($r);
    }
    // Les e-mails d'étape PARTIS, sans leur corps (prospect, étiquettes, date) :
    // l'entonnoir d'une étape coche « e-mail envoyé » pour tous ses dossiers
    // d'un coup, par la même règle que la fiche (étiquette = nom de l'étape).
    if ($method === 'GET' && $path === '/messages/etapes') {
        $mails = [];
        try {
            foreach (db()->query("SELECT prospect, tags, created_at FROM crm_messages
                                   WHERE direction = 'sortant' AND channel = 'email' AND status IN ('envoye', 'sent')
                                     AND tags IS NOT NULL AND tags <> '' AND prospect IS NOT NULL AND prospect <> ''
                                   ORDER BY created_at") as $r) {
                $mails[] = ['p' => (string) $r['prospect'], 'tags' => array_values(array_filter(array_map('trim', explode(',', (string) $r['tags'])))), 'at' => (string) $r['created_at']];
            }
        } catch (Throwable $e) { /* messagerie absente : aucune case cochée par l'e-mail */ }
        out(['mails' => $mails]);
    }
    if ($method === 'GET' && $path === '/messages/attachments') {
        $prospect  = isset($_GET['prospect']) && trim((string) $_GET['prospect']) !== '' ? (string) $_GET['prospect'] : null;
        $stageLbl  = isset($_GET['stage']) && trim((string) $_GET['stage']) !== '' ? (string) $_GET['stage'] : null;
        $stageIdx  = isset($_GET['stageIdx']) && is_numeric($_GET['stageIdx']) ? (int) $_GET['stageIdx'] : null;
        $nextIdx   = isset($_GET['nextIdx']) && is_numeric($_GET['nextIdx']) ? (int) $_GET['nextIdx'] : null;
        $langQ     = isset($_GET['lang']) && trim((string) $_GET['lang']) !== '' ? tr_lang($_GET['lang']) : null;
        try {
            $list = stage_attachments_list($prospect, $stageLbl, $stageIdx, $nextIdx, $langQ);
        } catch (Throwable $e) {
            // Best-effort : un aperçu de pièces jointes ne doit jamais empêcher
            // de composer l'e-mail.
            out(['attachments' => [], 'total' => 0, 'limit' => 18 * 1024 * 1024, 'partial' => true]);
        }
        $total = 0;
        foreach ($list as $a) $total += (int) $a['size'];
        out(['attachments' => $list, 'total' => $total, 'limit' => 18 * 1024 * 1024]);
    }
    if ($method === 'GET' && $path === '/messages') {
        out(['messages' => msgs_all($_GET), 'smtpConfigured' => smtp_configured(), 'imapConfigured' => imap_configured()]);
    }
    if ($method === 'POST' && $path === '/messages/fetch') {
        out(imap_fetch());
    }
    if ($method === 'GET' && $path === '/messages/unread') {
        out(['count' => msgs_unread_count()]);
    }
    if ($method === 'POST' && $path === '/messages/read') {
        out(['ok' => true, 'marked' => msgs_mark_read()]);
    }
    // Lecture unitaire : un message est marqué lu quand on l'ouvre (façon boîte mail).
    if ($method === 'POST' && preg_match('#^/messages/(\d+)/read$#', $path, $m)) {
        db()->prepare('UPDATE crm_messages SET read_at = NOW() WHERE id = ? AND read_at IS NULL')->execute([(int) $m[1]]);
        out(['ok' => true]);
    }
    if ($method === 'POST' && $path === '/messages') {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $u = crm_current_user();
        $res = msg_create($b, $u['name'] ?? null);
        $channel = (string) ($b['channel'] ?? 'email');
        audit_log($channel === 'note' ? 'note_added' : 'email_sent', 'message', (string) ($b['prospect'] ?? ''), ['channel' => $channel, 'subject' => mb_substr((string) ($b['subject'] ?? ''), 0, 120)]);
        out($res);
    }
    if ($method === 'POST' && preg_match('#^/messages/(\d+)/resend$#', $path, $m)) {
        out(msg_resend((int) $m[1]));
    }
    if ($method === 'PUT' && preg_match('#^/messages/(\d+)/tags$#', $path, $m)) {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        $tags = (is_array($b) && isset($b['tags']) && is_array($b['tags'])) ? $b['tags'] : [];
        // Normalise: trim, drop commas/empties, cap length & count, dedupe.
        $clean = [];
        foreach ($tags as $t) {
            $t = trim(str_replace(',', ' ', (string) $t));
            if ($t !== '' && !in_array($t, $clean, true)) $clean[] = mb_substr($t, 0, 40);
            if (count($clean) >= 12) break;
        }
        db()->prepare('UPDATE crm_messages SET tags = ? WHERE id = ?')
            ->execute([$clean ? implode(',', $clean) : null, (int) $m[1]]);
        out(['ok' => true, 'tags' => $clean]);
    }
    // Masquer / réafficher un message (on ne supprime jamais — traçabilité).
    if ($method === 'PUT' && preg_match('#^/messages/(\d+)/hidden$#', $path, $m)) {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        $hidden = (is_array($b) && !empty($b['hidden'])) ? 1 : 0;
        db()->prepare('UPDATE crm_messages SET hidden = ? WHERE id = ?')->execute([$hidden, (int) $m[1]]);
        out(['ok' => true, 'hidden' => (bool) $hidden]);
    }

    /* --- réglages (intégration IA + Google Calendar + e-mail SMTP) --- */
    if ($method === 'GET' && $path === '/settings') {
        // Chaque chargement du CRM passe ici, authentifié : c'est là qu'on
        // retient l'adresse publique du CRM pour l'API de la page franchise.
        crm_retenir_url_publique();
        out(settings_public());
    }
    if ($method === 'PUT' && $path === '/settings') {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        // Intégration Meta et destinataires des nouveaux leads : ouverts à
        // tout compte connecté (décision client, oct. 2026 : « laisse tout
        // ouvert »). `ignored` reste dans la réponse, toujours vide.
        $ignores = [];
        if (isset($b['anthropicApiKey']) && trim((string) $b['anthropicApiKey']) !== '') {
            setting_put('anthropic_api_key', trim((string) $b['anthropicApiKey']));
        }
        // Prompt du bouton « Corriger » des annotations : vide = retour au défaut.
        if (isset($b['followupDefaults']) && is_array($b['followupDefaults'])) {
            setting_put('followup_defaults', json_encode($b['followupDefaults'], JSON_UNESCAPED_UNICODE));
        }
        // Modèles par priorité : libellé, action, délai, document joint, e-mail.
        if (isset($b['priorityTiers']) && is_array($b['priorityTiers'])) {
            $clean = [];
            foreach ($b['priorityTiers'] as $code => $t) {
                if (!in_array($code, ['A', 'B', 'C', 'D'], true) || !is_array($t)) continue;
                $clean[$code] = [
                    'label' => mb_substr(trim((string) ($t['label'] ?? '')), 0, 40),
                    'action' => mb_substr(trim((string) ($t['action'] ?? '')), 0, 400),
                    'amount' => max(0, (int) ($t['amount'] ?? 0)),
                    // Relance cyclique : un rappel traité en repose aussitôt un
                    // autre, au même délai. C'est ce qui garde un C ou un D dans
                    // la file entre deux contacts.
                    'repeat' => !empty($t['repeat']),
                    'documentId' => max(0, (int) ($t['documentId'] ?? 0)),
                    // Questionnaire joint à la réponse : le même bouton connecté
                    // que les e-mails d'étape, sur un modèle de priorité.
                    'formId' => max(0, (int) ($t['formId'] ?? 0)),
                    'mailTrigger' => in_array($t['mailTrigger'] ?? '', ['classement', 'rappel'], true) ? (string) $t['mailTrigger'] : 'rappel',
                    'mailSubject' => mb_substr(trim((string) ($t['mailSubject'] ?? '')), 0, 200),
                    'mailBody' => (string) ($t['mailBody'] ?? ''),
                ];
            }
            setting_put('priority_tiers', json_encode($clean, JSON_UNESCAPED_UNICODE));
        }
        if (isset($b['notePolishPrompt'])) {
            setting_put('note_polish_prompt', trim((string) $b['notePolishPrompt']));
        }
        if (isset($b['aiModel']) && trim((string) $b['aiModel']) !== '') {
            setting_put('ai_model', trim((string) $b['aiModel']));
        }
        // e-mails du formulaire de la page franchise ; un modèle vidé revient au texte par défaut
        if (isset($b['leadMailEnabled'])) setting_put('lead_mail_enabled', !empty($b['leadMailEnabled']) ? '1' : '0');
        if (isset($b['leadMailTo'])) setting_put('lead_mail_to', mb_substr(trim((string) $b['leadMailTo']), 0, 400));
        foreach ([
            'leadAckSubject' => 'lead_ack_subject', 'leadAckBody' => 'lead_ack_body',
            'leadNotifySubject' => 'lead_notify_subject', 'leadNotifyBody' => 'lead_notify_body',
        ] as $in => $key) {
            if (isset($b[$in])) setting_put($key, (string) $b[$in]);
        }
        if (isset($b['googleServiceAccount']) && trim((string) $b['googleServiceAccount']) !== '') {
            $sa = json_decode((string) $b['googleServiceAccount'], true);
            if (!is_array($sa) || empty($sa['client_email']) || empty($sa['private_key'])) {
                out(['error' => 'bad_service_account'], 422);
            }
            setting_put('google_service_account_json', trim((string) $b['googleServiceAccount']));
        }
        if (isset($b['googleCalendarId'])) {
            setting_put('google_calendar_id', trim((string) $b['googleCalendarId']));
        }
        if (isset($b['googleCalendarId2'])) {
            setting_put('google_calendar_id_2', trim((string) $b['googleCalendarId2']));
        }
        if (isset($b['mapsApiKey'])) {
            setting_put('maps_api_key', trim((string) $b['mapsApiKey']));
        }
        if (isset($b['apptLocations']) && is_array($b['apptLocations'])) {
            $locs = [];
            foreach ($b['apptLocations'] as $it) {
                if (is_string($it)) $it = ['label' => '', 'address' => $it];
                if (!is_array($it)) continue;
                $label = mb_substr(trim((string) ($it['label'] ?? '')), 0, 120);
                $addr  = mb_substr(trim((string) ($it['address'] ?? '')), 0, 200);
                if ($label !== '' || $addr !== '') $locs[] = [
                    'label' => $label, 'address' => $addr,
                    'manager'      => mb_substr(trim((string) ($it['manager'] ?? '')), 0, 160),
                    'managerPhone' => mb_substr(trim((string) ($it['managerPhone'] ?? '')), 0, 60),
                    'managerEmail' => mb_substr(trim((string) ($it['managerEmail'] ?? '')), 0, 190),
                ];
            }
            setting_put('appt_locations', json_encode(array_slice($locs, 0, 100), JSON_UNESCAPED_UNICODE));
        }
        if (isset($b['docLayout'])) {
            setting_put('doc_layout', mb_substr((string) $b['docLayout'], 0, 20000));
        }
        if (isset($b['docBreakChapters']))    setting_put('doc_break_chapters', !empty($b['docBreakChapters']) ? '1' : '0');
        if (isset($b['docBreakSubchapters'])) setting_put('doc_break_subchapters', !empty($b['docBreakSubchapters']) ? '1' : '0');
        if (isset($b['mailLayout'])) setting_put('mail_layout', mb_substr((string) $b['mailLayout'], 0, 20000));
        if (isset($b['mailHtml']))   setting_put('mail_html', !empty($b['mailHtml']) ? '1' : '0');
        if (isset($b['siteUrl']))    setting_put('site_url', trim((string) $b['siteUrl']));
        if (isset($b['mailBcc']))    setting_put('mail_bcc', trim((string) $b['mailBcc']));
        foreach ([
            'rdvConfirmEmail' => 'rdv_confirm_email', 'rdvConfirmSms' => 'rdv_confirm_sms',
            'rdvConfirmWhatsapp' => 'rdv_confirm_whatsapp',
        ] as $in => $key) {
            if (isset($b[$in])) setting_put($key, !empty($b[$in]) ? '1' : '0');
        }
        foreach ([
            'rdvConfirmSubject' => 'rdv_confirm_subject', 'rdvConfirmBody' => 'rdv_confirm_body',
            'rdvConfirmSmsBody' => 'rdv_confirm_sms_body',
        ] as $in => $key) {
            if (isset($b[$in])) setting_put($key, trim((string) $b[$in]));
        }
        if (isset($b['gcalPushReminders'])) {
            setting_put('gcal_push_reminders', !empty($b['gcalPushReminders']) ? '1' : '0');
            reminders_gcal_sync();
        }
        // Intervalle d'actualisation automatique de la boîte mail (3–3600 s).
        if (isset($b['mailPollSeconds'])) setting_put('mail_poll_seconds', (string) max(3, min(3600, (int) $b['mailPollSeconds'])));
        if (isset($b['apptColors']) && is_array($b['apptColors'])) {
            $map = [];
            foreach ($b['apptColors'] as $k => $v) {
                $k = mb_substr(trim((string) $k), 0, 200); $v = (int) $v;
                if ($k !== '' && $v >= 1 && $v <= 11) $map[$k] = $v;
            }
            setting_put('appt_colors', json_encode($map, JSON_UNESCAPED_UNICODE));
        }
        // SMTP (e-mail) — the password is only overwritten when a new one is sent.
        if (isset($b['smtpHost']))     setting_put('smtp_host', trim((string) $b['smtpHost']));
        if (isset($b['smtpPort']))     setting_put('smtp_port', trim((string) $b['smtpPort']));
        if (isset($b['smtpUser']))     setting_put('smtp_user', trim((string) $b['smtpUser']));
        if (isset($b['smtpPass']) && trim((string) $b['smtpPass']) !== '') {
            setting_put('smtp_pass', (string) $b['smtpPass']);
        }
        // Meta (formulaires Facebook) — secrets écrasés seulement par une
        // nouvelle valeur, jamais par le champ vide d'un écran rechargé.
        if (isset($b['metaAppId']))  setting_put('meta_app_id', preg_replace('/[^0-9]/', '', (string) $b['metaAppId']));
        if (isset($b['metaPageId'])) setting_put('meta_page_id', preg_replace('/[^0-9]/', '', (string) $b['metaPageId']));
        if (isset($b['metaAppSecret']) && trim((string) $b['metaAppSecret']) !== '') setting_put('meta_app_secret', trim((string) $b['metaAppSecret']));
        if (isset($b['metaPageToken']) && trim((string) $b['metaPageToken']) !== '') setting_put('meta_page_token', trim((string) $b['metaPageToken']));
        if (array_key_exists('metaCallbackUrl', $b)) setting_put('meta_callback_url', trim((string) $b['metaCallbackUrl']));
        // Ce qui vient de changer rejoint la connexion partagée (Social & Ads).
        if (array_intersect(['metaAppId', 'metaPageId', 'metaAppSecret', 'metaPageToken', 'metaCallbackUrl'], array_keys($b))) meta_connexion_publier();
        // Langue et emplacement par formulaire. Seuls les formulaires envoyés
        // changent (clé absente = conservé). « Langue de Meta, aucun
        // emplacement » est GARDÉ tel quel, pas retiré : retiré, le formulaire
        // redevenait « jamais réglé », son nom (« FRANCHISE DOUR ») reproposait
        // Dour au chargement suivant, et le prochain « Enregistrer » l'écrivait
        // à la place du « aucun » choisi. Un emplacement archivé, attribué ou
        // inconnu n'est pas retenu, et le formulaire n'est PAS enregistré : il
        // garde son réglage d'avant. Écrit à « aucun », il passait pour validé
        // à la relecture et ses leads arrivaient sans emplacement — sans que
        // rien ne le rappelle. C'est dit (`warning`, `metaFormsRefus`).
        $formsRefus = [];
        if (array_key_exists('metaForms', $b) && is_array($b['metaForms'])) {
            // Lecture-fusion-écriture : l'écran Leads valide formulaire par
            // formulaire. Deux « Valider » simultanés (deux consultants)
            // relisaient le même réglage et le second effaçait le premier.
            // Verrou MySQL nommé ; s'il est indisponible, on écrit quand même.
            $verrou = false;
            try { $verrou = (int) db()->query("SELECT GET_LOCK('crm_meta_forms', 5)")->fetchColumn() === 1; } catch (Throwable $e) { /* sans verrou */ }
            $forms = meta_forms_cfg();
            $actifs = array_column(meta_forms_emplacements(), 'label', 'id');
            foreach ($b['metaForms'] as $fid => $f) {
                $fid = (string) $fid;
                if (!preg_match('/^\d{1,40}$/', $fid) || !is_array($f)) continue;
                $lang = in_array($f['lang'] ?? '', ['fr', 'nl', 'en'], true) ? (string) $f['lang'] : '';
                $opp = is_numeric($f['oppId'] ?? null) ? (int) $f['oppId'] : 0;
                if ($opp > 0 && !isset($actifs[$opp])) { $formsRefus[] = $fid; continue; }
                $forms[$fid] = ['lang' => $lang, 'oppId' => $opp > 0 ? $opp : null];
            }
            // (object) : un réglage vide s'écrit {} et non [].
            setting_put('meta_forms', json_encode((object) $forms, JSON_UNESCAPED_UNICODE));
            if ($verrou) { try { db()->query("SELECT RELEASE_LOCK('crm_meta_forms')"); } catch (Throwable $e) { /* libéré à la déconnexion */ } }
        }
        // SMS (SMSAPI) — même règle que SMTP : le jeton n'est écrasé que si un
        // nouveau est envoyé, jamais par le champ vide d'un écran rechargé.
        if (isset($b['smsFrom'])) setting_put('smsapi_from', trim((string) $b['smsFrom']));
        if (isset($b['smsRegion'])) setting_put('smsapi_region', strtolower(trim((string) $b['smsRegion'])) === 'pl' ? 'pl' : 'com');
        if (isset($b['smsToken']) && trim((string) $b['smsToken']) !== '') {
            setting_put('smsapi_token', trim((string) $b['smsToken']));
        }
        // Copie de supervision : une chaîne vide DÉSACTIVE la copie — on
        // enregistre donc la valeur telle quelle, sans retomber sur le défaut.
        if (array_key_exists('smsBcc', $b)) setting_put('sms_bcc', trim((string) $b['smsBcc']));
        if (array_key_exists('smsReponses', $b)) setting_put('sms_reponses', !empty($b['smsReponses']) ? '1' : '0');
        if (array_key_exists('smsReponseFrom', $b)) setting_put('sms_reponse_from', mb_substr(trim((string) $b['smsReponseFrom']), 0, 20));
        if (array_key_exists('smsDossierBody', $b)) {
            setting_put('sms_dossier_body', mb_substr(trim((string) $b['smsDossierBody']), 0, 600));
        }
        if (array_key_exists('smsPremierAuto', $b)) setting_put('sms_premier_auto', !empty($b['smsPremierAuto']) ? '1' : '0');
        if (array_key_exists('smsPremierMoi', $b)) setting_put('sms_premier_moi', mb_substr(trim((string) $b['smsPremierMoi']), 0, 40));
        if (isset($b['smtpFrom']))     setting_put('smtp_from', trim((string) $b['smtpFrom']));
        if (isset($b['smtpFromName'])) setting_put('smtp_from_name', trim((string) $b['smtpFromName']));
        if (isset($b['smtpSecure']) && in_array($b['smtpSecure'], ['tls', 'ssl', 'none'], true)) {
            setting_put('smtp_secure', (string) $b['smtpSecure']);
        }
        // Contenus de la landing (offre / chiffres clés / équipe) — JSON en
        // crm_settings ; listes bornées et champs tronqués par sécurité.
        if (array_key_exists('landingOffer', $b)) {
            $in = is_array($b['landingOffer']) ? array_slice($b['landingOffer'], 0, 9) : [];
            $outv = [];
            foreach ($in as $c) {
                if (!is_array($c)) continue;
                $t = mb_substr(trim((string) ($c['t'] ?? '')), 0, 160);
                if ($t === '') continue;
                $outv[] = [
                    't' => $t, 'b' => mb_substr(trim((string) ($c['b'] ?? '')), 0, 500),
                    'tNl' => mb_substr(trim((string) ($c['tNl'] ?? '')), 0, 160),
                    'bNl' => mb_substr(trim((string) ($c['bNl'] ?? '')), 0, 500),
                    'label' => mb_substr(trim((string) ($c['label'] ?? '')), 0, 80),
                    'labelNl' => mb_substr(trim((string) ($c['labelNl'] ?? '')), 0, 80),
                    'accent' => !empty($c['accent']),
                ];
            }
            setting_put('landing_offer', json_encode($outv, JSON_UNESCAPED_UNICODE));
        }
        if (array_key_exists('landingNumbers', $b) && is_array($b['landingNumbers'])) {
            $n = $b['landingNumbers'];
            $items = [];
            foreach (array_slice(is_array($n['items'] ?? null) ? $n['items'] : [], 0, 6) as $it) {
                if (!is_array($it)) continue;
                $label = mb_substr(trim((string) ($it['label'] ?? '')), 0, 120);
                if ($label === '') continue;
                $items[] = [
                    'value' => (float) ($it['value'] ?? 0),
                    'suffix' => mb_substr((string) ($it['suffix'] ?? ''), 0, 12),
                    'suffixNl' => mb_substr((string) ($it['suffixNl'] ?? ''), 0, 12),
                    'label' => $label, 'labelNl' => mb_substr(trim((string) ($it['labelNl'] ?? '')), 0, 120),
                ];
            }
            setting_put('landing_numbers', json_encode([
                'items' => $items,
                'note' => mb_substr(trim((string) ($n['note'] ?? '')), 0, 400),
                'noteNl' => mb_substr(trim((string) ($n['noteNl'] ?? '')), 0, 400),
            ], JSON_UNESCAPED_UNICODE));
        }
        if (array_key_exists('landingTeam', $b)) {
            $in = is_array($b['landingTeam']) ? array_slice($b['landingTeam'], 0, 3) : [];
            $groups = [];
            foreach ($in as $g) {
                if (!is_array($g)) continue;
                $label = mb_substr(trim((string) ($g['label'] ?? '')), 0, 80);
                $members = [];
                foreach (array_slice(is_array($g['members'] ?? null) ? $g['members'] : [], 0, 6) as $m) {
                    if (!is_array($m)) continue;
                    $name = mb_substr(trim((string) ($m['name'] ?? '')), 0, 100);
                    if ($name === '') continue;
                    $members[] = [
                        'avatar' => mb_substr(trim((string) ($m['avatar'] ?? '')), 0, 6),
                        'name' => $name,
                        'role' => mb_substr(trim((string) ($m['role'] ?? '')), 0, 100),
                        'roleNl' => mb_substr(trim((string) ($m['roleNl'] ?? '')), 0, 100),
                        'photo' => mb_substr(trim((string) ($m['photo'] ?? '')), 0, 300),
                    ];
                }
                if ($label === '' && !$members) continue;
                $groups[] = ['label' => $label, 'labelNl' => mb_substr(trim((string) ($g['labelNl'] ?? '')), 0, 80), 'members' => $members];
            }
            setting_put('landing_team', json_encode($groups, JSON_UNESCAPED_UNICODE));
        }
        // « adCampaigns » (ancienne liste Publicité) n'est plus écrit : ses
        // campagnes ont rejoint crm_campaigns (campaigns_absorb_ad).
        // Espace candidat : sections visibles + contact du tableau de bord.
        if (isset($b['portalSections']) && is_array($b['portalSections'])) {
            foreach (['videos', 'badges', 'documents', 'map', 'investors', 'agenda'] as $sec) {
                if (array_key_exists($sec, $b['portalSections'])) {
                    setting_put('portal_sec_' . $sec, !empty($b['portalSections'][$sec]) ? '1' : '0');
                }
            }
        }
        if (isset($b['portalN2Stage'])) setting_put('portal_n2_stage', (string) max(1, (int) $b['portalN2Stage']));
        if (isset($b['formNotifySubject'])) setting_put('form_notify_subject', trim((string) $b['formNotifySubject']));
        if (isset($b['formNotifyBody']))    setting_put('form_notify_body', trim((string) $b['formNotifyBody']));
        if (isset($b['portalContactEmail'])) setting_put('portal_contact_email', trim((string) $b['portalContactEmail']));
        if (isset($b['portalWhatsapp'])) setting_put('portal_whatsapp', trim((string) $b['portalWhatsapp']));
        // Contacts utilisés comme variables dans les e-mails d'étape.
        if (isset($b['recruiterEmail'])) setting_put('recruiter_email', trim((string) $b['recruiterEmail']));
        if (isset($b['brandRepEmail']))  setting_put('brand_rep_email', trim((string) $b['brandRepEmail']));
        if (isset($b['brandRepName']))   setting_put('brand_rep_name', trim((string) $b['brandRepName']));
        // Réception IMAP (réutilise les identifiants SMTP si non renseignés).
        if (isset($b['imapEnabled'])) setting_put('imap_enabled', !empty($b['imapEnabled']) ? '1' : '');
        if (isset($b['imapHost']))    setting_put('imap_host', trim((string) $b['imapHost']));
        if (isset($b['imapPort']))    setting_put('imap_port', trim((string) $b['imapPort']));
        if (isset($b['imapUser']))    setting_put('imap_user', trim((string) $b['imapUser']));
        if (isset($b['imapPass']) && trim((string) $b['imapPass']) !== '') setting_put('imap_pass', (string) $b['imapPass']);
        // Coûts de recrutement (dashboard d'analyse).
        foreach (['costFixed' => 'cost_fixed', 'costSignature' => 'cost_signature', 'costAds' => 'cost_ads', 'costFairs' => 'cost_fairs'] as $k => $col) {
            if (isset($b[$k]) && is_numeric($b[$k])) setting_put($col, (string) (float) $b[$k]);
        }
        // Motifs d'arrêt du parcours candidat (liste paramétrable par l'admin).
        if (array_key_exists('closureReasons', $b)) {
            $in = is_array($b['closureReasons']) ? array_slice($b['closureReasons'], 0, 40) : [];
            $reasons = [];
            foreach ($in as $r) {
                $r = mb_substr(trim((string) $r), 0, 120);
                if ($r !== '' && !in_array($r, $reasons, true)) $reasons[] = $r;
            }
            setting_put('closure_reasons', json_encode($reasons, JSON_UNESCAPED_UNICODE));
        }
        // Phases du parcours (Paramètres → Étapes). On accepte la liste vide :
        // c'est ainsi qu'on éteint les phases, et un tableau vide ne doit pas
        // être confondu avec « pas de clé » (qui, lui, ne touche à rien).
        if (array_key_exists('phases', $b)) {
            setting_put('stage_phases', json_encode(crm_clean_phases(is_array($b['phases']) ? $b['phases'] : []), JSON_UNESCAPED_UNICODE));
        }
        // Leads sans réponse. Les deux délais sont bornés et cohérents : une
        // clôture qui tomberait avant la relance ferait partir le dossier
        // sans qu'on l'ait jamais relancé.
        if (isset($b['leadSilence']) && is_array($b['leadSilence'])) {
            $l = $b['leadSilence'];
            if (array_key_exists('on', $l)) setting_put('lead_silence_on', !empty($l['on']) ? '1' : '0');
            if (isset($l['relance'])) setting_put('lead_silence_relance', (string) max(1, min(365, (int) $l['relance'])));
            if (isset($l['cloture'])) {
                $rel = (int) (setting('lead_silence_relance') ?: 7);
                setting_put('lead_silence_cloture', (string) max($rel + 1, min(365, (int) $l['cloture'])));
            }
            if (isset($l['motif'])) setting_put('lead_silence_motif', mb_substr(trim((string) $l['motif']), 0, 120) ?: 'Pas de réponse');
            if (array_key_exists('notify', $l)) setting_put('lead_silence_notify', !empty($l['notify']) ? '1' : '0');
        }
        // Signature électronique DocuSign (la clé privée n'est jamais réaffichée).
        if (isset($b['dsIntegrationKey'])) setting_put('docusign_integration_key', trim((string) $b['dsIntegrationKey']));
        if (isset($b['dsUserId']))         setting_put('docusign_user_id', trim((string) $b['dsUserId']));
        if (isset($b['dsAccountId']))      setting_put('docusign_account_id', trim((string) $b['dsAccountId']));
        if (isset($b['dsBaseUri']))        setting_put('docusign_base_uri', trim((string) $b['dsBaseUri']));
        if (isset($b['dsAuthBase']))       setting_put('docusign_auth_base', trim((string) $b['dsAuthBase']));
        if (isset($b['dsPrivateKey']) && trim((string) $b['dsPrivateKey']) !== '') setting_put('docusign_private_key', (string) $b['dsPrivateKey']);
        // `ignored` n'apparaît que si des champs ont été écartés : l'écran
        // peut alors dire « réservé à l'administrateur » au lieu de « enregistré ».
        if ($formsRefus) {
            out(settings_public() + ['ignored' => $ignores, 'metaFormsRefus' => $formsRefus, 'warning' => 'Emplacement non retenu pour '
                . (count($formsRefus) > 1 ? 'les formulaires ' : 'le formulaire ') . implode(', ', $formsRefus)
                . " : il n'est plus actif (archivé, attribué ou supprimé). Rien n'a été enregistré pour "
                . (count($formsRefus) > 1 ? 'ces formulaires' : 'ce formulaire') . ' : choisissez un autre emplacement.']);
        }
        if (!$ignores) out(settings_public());
        $quoi = [];
        foreach ($ignores as $k) {
            $quoi[str_starts_with($k, 'meta') ? 'meta' : 'mail'] = str_starts_with($k, 'meta')
                ? 'les réglages Facebook / Instagram' : 'les destinataires des nouveaux leads';
        }
        out(settings_public() + ['ignored' => $ignores,
            'warning' => 'Réservé à un administrateur : ' . implode(' et ', $quoi) . " n'ont pas été enregistrés."]);
    }
    // Envoyer un document à signer via DocuSign.
    if ($method === 'POST' && $path === '/docusign/send') {
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        out(docusign_send($b));
    }
    // Send a real test e-mail through the saved SMTP config (setup validation).
    /* --- SMS de test : un numéro, un bouton. C'est le seul moyen de savoir si
           le compte SMSAPI est réellement opérationnel (expéditeur validé, crédit,
           expéditeur autorisé) sans écrire à un candidat. --- */
    if ($method === 'POST' && $path === '/settings/test-sms') {
        if (!sms_configured()) out(['error' => 'sms_not_configured'], 400);
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        $to = is_array($b) ? trim((string) ($b['to'] ?? '')) : '';
        if ($to === '') out(['error' => 'to_required'], 422);
        $num = sms_e164($to);
        if ($num === '') out(['error' => 'bad_number', 'message' => "Numéro non reconnu. Attendu : 0470 12 34 56 ou +32 470 12 34 56."], 422);
        $r = sms_api_send($num, "Test — CRM L'Atelier By. Si vous recevez ce message, l'envoi de SMS fonctionne.");
        audit_log('sms_test', 'sms', $num, ['ok' => $r['ok']]);
        out(['ok' => $r['ok'], 'to' => $num, 'error' => $r['error'] ?? ''], $r['ok'] ? 200 : 502);
    }

    /* --- SMS d'accompagnement du dossier. Appelé APRÈS l'envoi de l'e-mail :
           un SMS qui annonce un e-mail jamais parti serait pire que pas de SMS.
           Consigné dans le fil du candidat comme une note, pour qu'on sache ce
           qui lui a été dit et quand. --- */
    if ($method === 'POST' && $path === '/sms') {
        if (!sms_configured()) out(['error' => 'sms_not_configured'], 400);
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        if (!is_array($b)) out(['error' => 'bad_body'], 422);
        $name = trim((string) ($b['candidate'] ?? ''));
        if ($name === '') out(['error' => 'candidate_required'], 422);
        $to = trim((string) ($b['to'] ?? ''));
        if ($to === '') {
            try {
                $st = db()->prepare('SELECT phone FROM crm_candidates WHERE name = ? LIMIT 1');
                $st->execute([$name]);
                $to = (string) ($st->fetchColumn() ?: '');
            } catch (Throwable $e) { /* colonne absente : le numéro doit venir du corps */ }
        }
        $num = sms_e164($to);
        if ($num === '') out(['error' => 'no_phone', 'message' => "Aucun numéro de téléphone exploitable pour « $name »."], 422);
        $text = trim((string) ($b['text'] ?? '')) !== '' ? trim((string) $b['text']) : sms_dossier_text($name);
        // WhatsApp n'existe pas chez SMSAPI : la demande est refusée proprement.
        $wa = strtolower(trim((string) ($b['channel'] ?? 'sms'))) === 'whatsapp';
        $canal = $wa ? 'WhatsApp' : 'SMS';
        // Étiquettes venues de l'appelant (« Étape », nom de l'étape) : sans
        // elles, un SMS d'étape se rangerait hors du fil, dans les notes libres.
        $tags = [$canal];
        foreach (array_slice(is_array($b['tags'] ?? null) ? $b['tags'] : [], 0, 6) as $t) {
            $t = trim((string) $t);
            if ($t !== '' && !in_array($t, $tags, true)) $tags[] = mb_substr($t, 0, 40);
        }
        $r = sms_api_send($num, $text, $wa, true);
        // Copie de supervision : elle part APRÈS le SMS au candidat et son sort
        // n'influence pas le résultat — un échec de copie ne doit pas laisser
        // croire que le candidat n'a rien reçu. Le destinataire est rappelé
        // dans la copie, sinon elle est illisible hors contexte.
        $bcc = sms_bcc();
        $bccOk = null;
        if ($r['ok'] && $bcc !== '' && $bcc !== $num) {
            $c = sms_api_send($bcc, sms_copie_texte($name, $num, $text), $wa);
            $bccOk = (bool) $c['ok'];
        }
        if ($r['ok']) {
            $u = crm_current_user();
            $ligne = msg_create([
                'prospect' => $name, 'direction' => 'sortant', 'channel' => 'note',
                'subject' => $canal . ' envoyé au ' . $num . ($bccOk === true ? ' (copie ' . $bcc . ')' : ''),
                'body' => $text, 'tags' => $tags,
            ], (string) ($u['name'] ?? ''));
            // L'accusé de l'opérateur se rangera sur cette ligne du fil.
            sms_suivi_poser(db(), (int) ($ligne['id'] ?? 0), $r);
        }
        audit_log('sms_send', 'candidate', $name, ['ok' => $r['ok'], 'to' => $num, 'channel' => $wa ? 'whatsapp' : 'sms', 'bcc' => $bcc, 'bccOk' => $bccOk]);
        out(['ok' => $r['ok'], 'to' => $num, 'bcc' => $bccOk === null ? '' : $bcc, 'bccOk' => $bccOk, 'text' => $text, 'error' => $r['error'] ?? ''], $r['ok'] ? 200 : 502);
    }

    /* Le SMS « je viens de vous envoyer un e-mail » qui suit l'e-mail de
     * l'étape 1 envoyé depuis la fiche (client, oct. 2026 — maquette C : une
     * case cochée d'office dans l'aperçu). GET = composé, rien ne part (le
     * texte dans sa langue, son mobile, la copie) ; POST = envoyé + copie
     * complète + fil. Règles : lib/sms.php (les mêmes que l'accusé automatique
     * et l'envoi groupé de l'API franchise). */
    if (($method === 'GET' || $method === 'POST') && $path === '/sms/premier-mail') {
        $b = $method === 'POST' ? json_decode(file_get_contents('php://input') ?: 'null', true) : $_GET;
        $nom = trim((string) (is_array($b) ? ($b['nom'] ?? '') : ''));
        if ($nom === '') out(['error' => 'nom_requis'], 422);
        try {
            $st = db()->prepare('SELECT * FROM crm_candidates WHERE name = ? ORDER BY closed, id LIMIT 1');
            $st->execute([$nom]);
            $f = $st->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) { $f = false; }
        if (!$f) out(['error' => 'introuvable'], 404);
        if ($method === 'GET') {
            out(sms_premier_composer(db(), $f, sms_moi_consultant()) + ['copie' => sms_bcc()]);
        }
        $u = crm_current_user();
        $r = sms_premier_envoyer(db(), $f, sms_moi_consultant(), (string) ($u['name'] ?? ''));
        audit_log('sms_premier_mail', 'candidate', $nom, ['statut' => $r['statut'], 'to' => $r['to'] ?? '', 'copie' => $r['copie'] ?? '']);
        out($r, in_array($r['statut'], ['envoye'], true) ? 200 : 422);
    }

    if ($method === 'POST' && $path === '/settings/test-email') {
        if (!smtp_configured()) out(['error' => 'smtp_not_configured'], 400);
        $b = json_decode(file_get_contents('php://input') ?: 'null', true);
        $to = is_array($b) ? trim((string) ($b['to'] ?? '')) : '';
        if ($to === '') $to = (string) setting('smtp_from');
        $err = null;
        $reply = null;
        // Le test porte un lien : c'est la seule façon de voir, dans le message
        // REÇU, si l'habillage HTML arrive jusqu'au logiciel de messagerie.
        // Sans HTML, une adresse doit rester écrite en entier pour être
        // cliquable — le libellé « Ici notre formulaire » n'existe pas en texte.
        $exemple = rtrim(crm_portal_url(), '/') . '/#q=exemple-de-lien';
        $corpsTest = "Ceci est un e-mail de test envoyé depuis le CRM L'Atelier By.\n\n"
            . "Si vous le recevez, la configuration SMTP fonctionne correctement.\n\n"
            . "Vérification de l'affichage des liens — la ligne ci-dessous doit apparaître "
            . "comme un bouton, et celle d'après comme « Ici notre formulaire » :\n\n"
            . "👉 Remplir le questionnaire : " . $exemple . "\n\n"
            . "Au fil du texte : " . $exemple . " doit se lire, pas s'épeler.";
        $ok = smtp_send(
            $to,
            'Test — Messagerie L\'Atelier By',
            $corpsTest,
            $err, [], mail_html_for($corpsTest), [], $reply
        );
        // Le test laisse une trace dans la Messagerie, comme tout autre envoi :
        // « je l'ai reçu dans ma boîte mais je ne le vois pas dans l'appli »
        // n'est une question que si l'application ne le consigne pas.
        try {
            db()->prepare('INSERT INTO crm_messages (prospect, direction, channel, to_addr, from_addr, subject, body, status, error, tags, created_by) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([
                    null, 'sortant', 'email', $to, (string) setting('smtp_from'),
                    'Test — Messagerie L\'Atelier By',
                    "E-mail de test.\n\nServeur : " . (string) setting('smtp_host')
                        . "\nRéponse : " . (string) ($reply ?? '—'),
                    $ok ? 'envoye' : 'echec', $err, 'Test',
                    (string) (crm_current_user()['name'] ?? ''),
                ]);
        } catch (Throwable $e) { /* journal indisponible : le test reste valable */ }
        // L'expéditeur réel et le serveur utilisés : un test « envoyé » mais
        // jamais reçu se joue presque toujours sur ces deux valeurs.
        out([
            'ok' => $ok, 'to' => $to, 'error' => $err, 'reply' => $reply,
            'from' => (string) setting('smtp_from'), 'host' => (string) setting('smtp_host'),
            'bcc' => mail_bcc_list($to),
            // Sans habillage HTML, aucun libellé de lien n'est possible : le
            // message part en texte brut, adresses écrites en entier.
            'html' => mail_html_enabled(),
        ], $ok ? 200 : 502);
    }
    // Tester la connexion Google Agenda (création + suppression d'un événement témoin).
    if ($method === 'POST' && $path === '/settings/test-gcal') {
        if (!gcal_configured()) out(['error' => 'gcal_not_configured'], 400);
        $res = ['primary' => gcal_probe((string) setting('google_calendar_id'))];
        $cal2 = setting('google_calendar_id_2');
        if ($cal2) $res['secondary'] = gcal_probe((string) $cal2);
        $res['ok'] = $res['primary']['ok'] && (!isset($res['secondary']) || $res['secondary']['ok']);
        if (!$res['ok']) $res['accessible'] = gcal_calendar_list();   // aide au diagnostic
        out($res);
    }

    out(['error' => 'not_found', 'path' => $path], 404);
} catch (Throwable $e) {
    error_log('crm api: ' . $e->getMessage());
    out(['error' => 'server_error'], 500);
}

/** Recherche globale : candidats, e-mails, contrats (documents), modèles. */
function crm_search(string $q): array
{
    $q = trim($q);
    if (mb_strlen($q) < 2) return ['results' => []];
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $out = [];
    // Candidats
    $st = db()->prepare("SELECT name, zone, closed FROM crm_candidates WHERE name LIKE ? OR zone LIKE ? ORDER BY closed, name LIMIT 6");
    $st->execute([$like, $like]);
    foreach ($st->fetchAll() as $r) $out[] = ['type' => 'candidat', 'title' => (string) $r['name'], 'sub' => (string) $r['zone'] . ($r['closed'] ? ' · clôturé' : ''), 'ref' => (string) $r['name']];
    // E-mails
    $st = db()->prepare("SELECT subject, prospect, direction FROM crm_messages WHERE hidden = 0 AND (subject LIKE ? OR body LIKE ? OR to_addr LIKE ? OR from_addr LIKE ? OR prospect LIKE ?) ORDER BY created_at DESC LIMIT 6");
    $st->execute([$like, $like, $like, $like, $like]);
    foreach ($st->fetchAll() as $r) $out[] = ['type' => 'mail', 'title' => (string) ($r['subject'] ?: '(sans objet)'), 'sub' => ($r['direction'] === 'entrant' ? 'Reçu' : 'Envoyé') . ($r['prospect'] ? ' · ' . $r['prospect'] : ''), 'ref' => (string) ($r['prospect'] ?? '')];
    // Contrats (documents générés / téléversés)
    try {
        $st = db()->prepare("SELECT id, name, prospect, status FROM crm_documents WHERE name LIKE ? OR prospect LIKE ? ORDER BY id DESC LIMIT 6");
        $st->execute([$like, $like]);
        foreach ($st->fetchAll() as $r) $out[] = ['type' => 'contrat', 'title' => (string) $r['name'], 'sub' => trim(((string) ($r['prospect'] ?? '')) . ($r['status'] ? ' · ' . $r['status'] : '')) ?: 'Document', 'ref' => (string) $r['id']];
    } catch (Throwable $e) { /* table absente : ignore */ }
    // Modèles
    try {
        $st = db()->prepare("SELECT id, name, stage_label FROM crm_doc_templates WHERE name LIKE ? OR stage_label LIKE ? ORDER BY name LIMIT 6");
        $st->execute([$like, $like]);
        foreach ($st->fetchAll() as $r) $out[] = ['type' => 'modele', 'title' => (string) $r['name'], 'sub' => $r['stage_label'] ? 'Étape : ' . $r['stage_label'] : 'Modèle', 'ref' => (string) $r['id']];
    } catch (Throwable $e) { /* table absente : ignore */ }
    $extrait = fn (string $t): string => mb_substr(trim(preg_replace('/\s+/', ' ', $t) ?? ''), 0, 70) . (mb_strlen(trim($t)) > 70 ? '…' : '');
    // Annotations des fiches — publiques ET privées (le CRM est interne) ;
    // le résultat ouvre la fiche du candidat.
    try {
        $st = db()->prepare('SELECT n.body, n.is_private, c.name FROM crm_notes n JOIN crm_candidates c ON c.id = n.candidate_id WHERE n.body LIKE ? ORDER BY n.id DESC LIMIT 6');
        $st->execute([$like]);
        foreach ($st->fetchAll() as $r) $out[] = ['type' => 'note', 'title' => (string) $r['name'], 'sub' => 'Note ' . ($r['is_private'] ? 'privée' : 'publique') . ' : ' . $extrait((string) $r['body']), 'ref' => (string) $r['name']];
    } catch (Throwable $e) { /* table absente : ignore */ }
    // Messages de la chatbox (candidat ↔ consultant) — ouvre la fiche aussi.
    try {
        // COLLATE : crm_candidates (general_ci) et crm_chat_messages (unicode_ci)
        // n'ont pas la même collation — sans lui, la jointure jette une 1267.
        $st = db()->prepare('SELECT m.body, m.sender_name, c.name FROM crm_chat_messages m JOIN crm_candidates c ON LOWER(c.email) COLLATE utf8mb4_unicode_ci = m.chat_email WHERE m.body LIKE ? ORDER BY m.id DESC LIMIT 6');
        $st->execute([$like]);
        foreach ($st->fetchAll() as $r) $out[] = ['type' => 'note', 'title' => (string) $r['name'], 'sub' => 'Chatbox (' . (string) $r['sender_name'] . ') : ' . $extrait((string) $r['body']), 'ref' => (string) $r['name']];
    } catch (Throwable $e) { /* table absente : ignore */ }
    // Emplacements (page franchise) et implantations (back-office).
    try {
        $st = db()->prepare('SELECT id, city, spot, status FROM cd_opportunities WHERE archived = 0 AND (city LIKE ? OR spot LIKE ? OR status LIKE ? OR postal_code LIKE ?) ORDER BY position LIMIT 6');
        $st->execute([$like, $like, $like, $like]);
        foreach ($st->fetchAll() as $r) $out[] = ['type' => 'emplacement', 'title' => trim((string) $r['city'] . ' — ' . (string) $r['spot'], ' —'), 'sub' => 'Emplacement' . ($r['status'] ? ' · ' . $r['status'] : ''), 'ref' => (string) $r['id']];
    } catch (Throwable $e) { /* table absente : ignore */ }
    try {
        $st = db()->prepare('SELECT crm_loc_id, crm_loc_code, crm_loc_nom, crm_loc_ville, crm_loc_adresse FROM crm_loc WHERE crm_loc_nom LIKE ? OR crm_loc_ville LIKE ? OR crm_loc_adresse LIKE ? OR crm_loc_code LIKE ? LIMIT 6');
        $st->execute([$like, $like, $like, $like]);
        foreach ($st->fetchAll() as $r) $out[] = ['type' => 'implantation', 'title' => (string) ($r['crm_loc_nom'] ?: $r['crm_loc_ville']), 'sub' => trim((string) $r['crm_loc_code'] . ' · ' . (string) ($r['crm_loc_adresse'] ?? ''), ' ·'), 'ref' => (string) $r['crm_loc_id']];
    } catch (Throwable $e) { /* table absente : ignore */ }
    // Rendez-vous (titre, lieu, notes, candidat).
    try {
        $st = db()->prepare("SELECT prospect, title, location, starts_at FROM crm_appointments WHERE prospect LIKE ? OR title LIKE ? OR location LIKE ? OR notes LIKE ? ORDER BY starts_at DESC LIMIT 6");
        $st->execute([$like, $like, $like, $like]);
        foreach ($st->fetchAll() as $r) $out[] = ['type' => 'rdv', 'title' => (string) ($r['title'] ?: 'Rendez-vous') . ($r['prospect'] ? ' · ' . $r['prospect'] : ''), 'sub' => trim(substr((string) $r['starts_at'], 0, 16) . ' · ' . (string) ($r['location'] ?? ''), ' ·'), 'ref' => (string) ($r['prospect'] ?? '')];
    } catch (Throwable $e) { /* table absente : ignore */ }
    return ['results' => $out];
}

function read_state(): array
{
    ensure_crm_marketing_schema();
    ensure_followup_schema();
    ensure_parcours_schema();
    // Questionnaires remplis depuis l'espace candidat : on les classe avant de
    // composer l'état, sinon le consultant lirait une priorité déjà périmée.
    try { ensure_forms_schema(); form_score_drain(); } catch (Throwable $e) { /* le score ne bloque pas la lecture */ }
    // Les deux compteurs sont lus AVANT les fiches (mais après le classement
    // ci-dessus, qui peut lui-même avancer la révision). Lus à la fin, une
    // fiche arrivée pendant la lecture repartait avec un compteur « à jour »
    // sans être dans la liste — et l'onglet ne la redemandait jamais. Lus au
    // début, le pire est un rechargement de trop.
    // Les cases de la feuille du parcours se posent AVANT la lecture de la
    // révision : la reprise l'avance, la réponse doit porter la nouvelle.
    crm_ensure_stage_appt_date();
    crm_jalons_feuille_2026_10();
    crm_jalons_correctif_2026_10();
    crm_nouveau_raz_2026_10();
    crm_arret_b2b_halle_2026_10();
    crm_opp_noms_2026_10();
    // Rebonds pas encore lus (relevés avant que la règle existe, ou par un
    // autre chemin) : rattachés AVANT la lecture des compteurs, la réponse
    // porte donc déjà leur effet.
    try { ensure_forms_schema(); } catch (Throwable $e) { /* colonne opened_at : sans gravité */ }
    rebonds_rattacher();
    $rev = (int) (setting('state_rev') ?? 0);
    $seen = (int) (setting('state_seen') ?? 0);
    $pdo = db();
    // stages + their docs
    crm_ensure_stage_appt_date();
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
            'needsAppointment' => (bool) ($s['needs_appointment'] ?? 0),
            'apptDurationMin'  => (int) ($s['appt_duration_min'] ?? 60),
            'apptLocation'     => $s['appt_location'] ?? '',
            'apptDate'         => $s['appt_date'] ?? null,
            'durationDays'     => isset($s['duration_days']) && $s['duration_days'] !== null ? (int) $s['duration_days'] : null,
            'formButton'       => (int) ($s['form_button'] ?? 1) === 1,
            'directLink'       => (int) ($s['direct_link'] ?? 0) === 1,
            // Pièces jointes — voir ensure_parcours_schema().
            'attachCandidateDocs' => (int) ($s['attach_candidate_docs'] ?? 1) === 1,
            'attachStageFiles'    => (int) ($s['attach_stage_files'] ?? 1) === 1,
            'attachNextPrep'      => (int) ($s['attach_next_prep'] ?? 1) === 1,
            // Drapeaux du parcours — voir ensure_parcours_schema().
            // Canaux de notification à la validation de l'étape.
            'notifyEmail'      => (int) ($s['notify_email'] ?? 1) === 1,
            'notifySms'        => (int) ($s['notify_sms'] ?? 0) === 1,
            'notifyWhatsapp'   => (int) ($s['notify_whatsapp'] ?? 0) === 1,
            'smsBody'          => (string) ($s['sms_body'] ?? ''),
            // Rappel AVANT l'échéance de l'étape (0 = aucun).
            'remindDays'       => (int) ($s['remind_days'] ?? 0),
            'remindEmail'      => (int) ($s['remind_email'] ?? 1) === 1,
            'remindSms'        => (int) ($s['remind_sms'] ?? 0) === 1,
            'remindWhatsapp'   => (int) ($s['remind_whatsapp'] ?? 0) === 1,
            'remindSubject'    => (string) ($s['remind_subject'] ?? ''),
            'remindBody'       => (string) ($s['remind_body'] ?? ''),
            'isBascule'        => (int) ($s['is_bascule'] ?? 0) === 1,
            'awaitsCandidate'  => (int) ($s['awaits_candidate'] ?? 0) === 1,
            'triggersDossierNotify' => (int) ($s['triggers_dossier_notify'] ?? 0) === 1,
            // Consultants qui s'occupent de l'étape (ids crm_users ; [] = personne).
            'ownerIds'         => crm_stage_owner_ids($s['owner_ids'] ?? null),
            // Cases à cocher de l'étape + délai minimum avant validation.
            'jalons'           => crm_stage_jalons($s['jalons'] ?? null),
            'delaiMin'         => isset($s['delai_min']) && (int) $s['delai_min'] > 0 ? (int) $s['delai_min'] : null,
            'delaiUnite'       => ($s['delai_unite'] ?? '') === 'mois' ? 'mois' : 'jours',
            'delaiDepuis'      => isset($s['delai_depuis']) && $s['delai_depuis'] !== null ? (int) $s['delai_depuis'] : null,
            // Relance & inactivité : surcharges de l'étape (null/absent = hérité).
            'fu'               => !empty($s['fu_config']) ? (json_decode((string) $s['fu_config'], true) ?: null) : null,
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
        $notesByCand[$n['candidate_id']][] = ['text' => $n['body'], 'private' => (bool) $n['is_private'], 'author' => $n['author'], 'date' => $n['date_label'], 'stageIdx' => isset($n['stage_idx']) && $n['stage_idx'] !== null ? (int) $n['stage_idx'] : null, 'starred' => (bool) ($n['starred'] ?? 0), 'type' => $n['note_type'] ?? null, 'subType' => $n['note_subtype'] ?? null];
    }
    $docsByCand = [];
    // Lecture tolérante : l'état des documents reçus est un confort, pas la
    // colonne vertébrale du CRM. S'il devient illisible, on rend quand même
    // les fiches — un consultant préfère ses candidats sans les coches à un
    // écran vide (c'est exactement ce qui est arrivé le 3 septembre 2026).
    try {
        foreach ($pdo->query('SELECT * FROM crm_candidate_docs')->fetchAll() as $d) {
            $docsByCand[$d['candidate_id']][$d['stage_idx'] . '|' . $d['doc_name']] = ['received' => (bool) $d['received'], 'file' => $d['file_name']];
        }
    } catch (Throwable $e) { /* sans état de dépôt */ }
    // Profil rempli dans le portail candidat (cd_candidates + cd_applications),
    // rattaché par e-mail. Lecture seule et tolérante (tables portail absentes -> ignoré).
    $portalByEmail = [];
    try {
        $rows = $pdo->query(
            'SELECT cc.email, cc.age, cc.level, cc.completion, cc.applied_on,
                    app.parcours, app.exp_boul, app.dispo, app.zone AS app_zone,
                    app.apport, app.need_bank, app.need_subord, app.motivation
               FROM cd_candidates cc
               JOIN cd_applications app ON app.candidate_id = cc.id
              ORDER BY app.id ASC'
        )->fetchAll();
        foreach ($rows as $r) {
            $em = strtolower(trim((string) ($r['email'] ?? '')));
            if ($em === '') continue;
            $portalByEmail[$em] = [        // dernier dossier gagne (ORDER BY id ASC)
                'parcours'   => $r['parcours'],
                'expBoul'    => $r['exp_boul'],
                'dispo'      => $r['dispo'],
                'zone'       => $r['app_zone'],
                'apport'     => $r['apport'] !== null ? (int) $r['apport'] : null,
                'needBank'   => $r['need_bank'],
                'needSubord' => $r['need_subord'],
                'motivation' => $r['motivation'],
                'age'        => $r['age'] !== null ? (int) $r['age'] : null,
                'level'      => $r['level'] !== null ? (int) $r['level'] : null,
                'completion' => $r['completion'] !== null ? (int) $r['completion'] : null,
                'appliedOn'  => $r['applied_on'],
            ];
        }
    } catch (Throwable $e) { /* portail non joignable — pas de profil */ }

    // Premier e-mail réellement PARTI vers chaque fiche (par son nom, ou à
    // son adresse) : le badge abricot « Nouveau » du Parcours s'éteint dès
    // qu'il est parti (client, oct. 2026 : « une fois que le premier mail a
    // été envoyé — étape 1, Dossier reçu — il n'est plus nouveau »). Un
    // brouillon ou un échec ne compte pas.
    // Et, pour la colonne « 1er e-mail » du Parcours, ce qu'il en est advenu
    // (parti, reçu, revenu, échec, jamais) — premier_mail_etats().
    $premierMail = premier_mail_etats($pdo);

    // Dernier SMS SUIVI envoyé à chaque fiche (accusé de l'opérateur) : jamais
    // remis = motif « 📵 SMS non délivré » du Parcours (lib/sms.php). Un SMS
    // remis ensuite efface l'alerte (c'est alors lui le dernier).
    $smsKo = [];
    try {
        if (sms_suivi_colonnes($pdo)) {
            foreach ($pdo->query("SELECT prospect, subject, sms_statut, sms_statut_at, created_at FROM crm_messages
                                  WHERE direction = 'sortant' AND sms_statut IS NOT NULL AND sms_statut <> ''
                                    AND prospect IS NOT NULL AND prospect <> '' ORDER BY id") as $m) {
                $k = (string) $m['prospect'];
                $smsKo[$k] = in_array((string) $m['sms_statut'], SMS_STATUTS_ECHEC, true)
                    ? ['statut' => (string) $m['sms_statut'], 'at' => (string) ($m['sms_statut_at'] ?: $m['created_at']),
                       'to' => preg_match('/\+\d{8,15}/', (string) $m['subject'], $t) ? $t[0] : '']
                    : null;
            }
        }
    } catch (Throwable $e) { /* messagerie pas encore installée */ }

    // Réponses SMS non lues, par fiche : le motif « 💬 Réponse SMS » du Parcours.
    $smsNonLu = [];
    try {
        foreach ($pdo->query("SELECT prospect, body, created_at FROM crm_messages WHERE direction = 'entrant' AND channel = 'sms'
                              AND read_at IS NULL AND hidden = 0 AND prospect IS NOT NULL AND prospect <> '' ORDER BY created_at") as $m) {
            $k = (string) $m['prospect'];
            $smsNonLu[$k] = ['n' => ($smsNonLu[$k]['n'] ?? 0) + 1, 'texte' => mb_substr((string) $m['body'], 0, 160), 'at' => (string) $m['created_at']];
        }
    } catch (Throwable $e) { /* messagerie pas encore installée */ }

    // Photo du candidat (questionnaire ou fiche) : sa date seulement — l'image
    // se lit par GET /candidates/photo. Sur la fiche, sinon à son adresse.
    $photoId = []; $photoEm = [];
    try {
        foreach ($pdo->query('SELECT cand_id, email, created_at FROM crm_cand_photos') as $ph) {
            if ($ph['cand_id'] !== null) $photoId[(int) $ph['cand_id']] = (string) $ph['created_at'];
            elseif ((string) $ph['email'] !== '') $photoEm[strtolower((string) $ph['email'])] = (string) $ph['created_at'];
        }
    } catch (Throwable $e) { /* pas encore de photo */ }

    $candidates = [];
    foreach ($pdo->query('SELECT * FROM crm_candidates ORDER BY position')->fetchAll() as $c) {
        $em = strtolower(trim((string) ($c['email'] ?? '')));
        $candidates[] = [
            'name' => $c['name'], 'zone' => $c['zone'], 'stageIdx' => (int) $c['stage_idx'],
            // Emplacement visé, par identifiant. `zone` reste le libellé affiché ;
            // `oppId` est la seule clé fiable pour « qui travaille sur Namur ? ».
            'oppId' => isset($c['opp_id']) && $c['opp_id'] !== null ? (int) $c['opp_id'] : null,
            'lang' => tr_lang($c['lang'] ?? 'fr'),
            'email' => $c['email'] ?? '',
            'waiting' => (bool) $c['waiting'], 'updated' => $c['updated_label'],
            'docState' => $docsByCand[$c['id']] ?? (object) [],
            'notes' => $notesByCand[$c['id']] ?? [],
            'closed' => (bool) $c['closed'], 'closureNote' => $c['closure_note'] ?? '', 'closureReason' => $c['closure_reason'] ?? '', 'closedDate' => $c['closed_date'] ?? '',
            // Arrêt du parcours : étape exacte de l'arrêt + utilisateur ayant clôturé (audit).
            'closedStageIdx' => isset($c['closed_stage_idx']) && $c['closed_stage_idx'] !== null ? (int) $c['closed_stage_idx'] : null,
            'closedBy'   => (string) ($c['closed_by'] ?? ''),
            // Saisie manuelle & marketing (module Analyse).
            'firstName'  => (string) ($c['first_name'] ?? ''),
            'lastName'   => (string) ($c['last_name'] ?? ''),
            'phone'      => (string) ($c['phone'] ?? ''),
            'leadStatus' => (string) ($c['lead_status'] ?? ''),
            'source'     => (string) ($c['source'] ?? ''),
            'campaignId' => isset($c['campaign_id']) && $c['campaign_id'] !== null ? (int) $c['campaign_id'] : null,
            'manual'     => (bool) ($c['is_manual'] ?? 0),
            'notesText'  => (string) ($c['notes_text'] ?? ''),
            'postalCode' => (string) ($c['postal_code'] ?? ''),
            'localite'   => (string) ($c['localite'] ?? ''),
            'createdBy'  => (string) ($c['created_by'] ?? ''),
            'createdAt'  => (string) ($c['created_at'] ?? ''),
            // Badges de fraîcheur : dernière validation d'étape (vide = jamais).
            'stageChangedAt' => (string) ($c['stage_changed_at'] ?? ''),
            // Date de validation de chaque étape franchie, et cases cochées à
            // la main (la feuille du parcours) — toujours des objets.
            'stageDates'     => crm_json_objet($c['stage_dates'] ?? null),
            'jalons'         => crm_json_objet($c['jalons_etat'] ?? null),
            'formule'        => isset($c['formule']) && in_array((int) $c['formule'], [1, 2, 3], true) ? (int) $c['formule'] : null,
            // Profil : sexe + tranche d'âge (badges de la fiche).
            'gender'     => (string) ($c['gender'] ?? ''),
            'ageBracket' => (string) ($c['age_bracket'] ?? ''),
            // Priorité commerciale A/B/C/D (vide = non classé).
            'priority'   => (string) ($c['priority'] ?? ''),
            // Relances : dernière activité connue (côté fiche) + archivage automatique.
            'lastActivityAt' => (string) ($c['last_activity_at'] ?? ''),
            // Dernière arrivée du lead par lui-même (voir la colonne lead_at).
            'leadAt'         => (string) ($c['lead_at'] ?? ''),
            // Premier e-mail parti vers lui (vide = aucun) — lu, jamais écrit.
            'premierMailAt'  => $premierMail[(string) $c['name']]['premier'] ?? '',
            // Ce qu'il est advenu du premier e-mail (null = messagerie illisible) — lu, jamais écrit.
            'premierMail'    => $premierMail[(string) $c['name']]['etat'] ?? null,
            // Badge « Nouveau » retiré d'un bloc à cette date (vide = jamais) — lu, jamais écrit.
            'nouveauRetire'  => (string) ($c['nouveau_retire'] ?? ''),
            'nlStop'         => !empty($c['nl_stop']),
            'nlStopAt'       => (string) ($c['nl_stop'] ?? ''),
            // Liste de diffusion : '' reçoit · 'non' · 'retire' — lu, jamais écrit (POST /nl/liste).
            'nlChoix'        => in_array($c['nl_choix'] ?? '', ['non', 'retire'], true) ? (string) $c['nl_choix'] : '',
            // « Je suis intéressé(e) » cliqué dans une newsletter : quand et pour
            // quoi (vide = jamais) — lu, jamais écrit (POST /nl/interet).
            'reactiveAt'     => (string) ($c['reactive_at'] ?? ''),
            'reactiveMotif'  => (string) ($c['reactive_motif'] ?? ''),
            // Réponses SMS pas encore lues (null = aucune) — lu, jamais écrit.
            'smsNonLu'       => $smsNonLu[(string) $c['name']] ?? null,
            // Dernier SMS jamais remis (null = aucun, ou remis depuis, ou numéro
            // changé depuis : l'alerte visait l'ancien) — lu, jamais écrit.
            'smsNonDelivre'  => (($ko = $smsKo[(string) $c['name']] ?? null) && ($ko['to'] === '' || $ko['to'] === sms_e164((string) ($c['phone'] ?? '')))) ? $ko : null,
            // Photo du candidat : date de dépôt ('' = aucune) — lu, jamais écrit.
            'photoAt'        => $photoId[(int) $c['id']] ?? ($em !== '' ? ($photoEm[$em] ?? '') : ''),
            'autoArchived'   => (int) ($c['auto_archived'] ?? 0) === 1,
            // Contact tant que l'appel n'a pas eu lieu, candidat ensuite. Le
            // serveur est seul juge de ce champ (voir write_state) : le
            // navigateur le lit, il ne le décide pas.
            'personStatus' => ((string) ($c['person_status'] ?? 'contact')) === 'candidat' ? 'candidat' : 'contact',
            'convertedAt'  => (string) ($c['converted_at'] ?? ''),
            'convertedBy'  => (string) ($c['converted_by'] ?? ''),
            'portal' => ($em !== '' && isset($portalByEmail[$em])) ? $portalByEmail[$em] : null,
        ];
    }
    // Révision de l'état : sert à détecter qu'un autre consultant a enregistré
    // entre-temps (voir write_state) et à refuser un écrasement aveugle.
    // `seen` : compteur des fiches créées hors CRM (voir GET /state). Lui
    // seul ne part qu'ici et dans « rien de neuf » — jamais dans la réponse
    // d'un enregistrement, sinon l'onglet le croirait vu sans avoir la fiche.
    return ['stages' => $stages, 'candidates' => $candidates, 'zones' => $zones,
            'rev' => $rev, 'seen' => $seen];
}

/** Écrit tout l'état du CRM et renvoie la nouvelle révision. */
function write_state(array $st): int
{
    // Garde-fou : l'écriture remplace TOUT le CRM. Un corps tronqué (requête
    // interrompue, appel mal formé) ne doit pas effacer étapes et candidats.
    if (!isset($st['stages']) || !is_array($st['stages']) || $st['stages'] === []
        || !isset($st['candidates']) || !is_array($st['candidates'])) {
        out(['error' => 'incomplete_state', 'message' => 'État incomplet : « stages » et « candidates » sont requis.'], 422);
    }
    ensure_parcours_schema();
    $actor = crm_current_user();

    // Contrôle de concurrence : le navigateur renvoie la révision qu'il a chargée.
    // Si un autre consultant a enregistré depuis, on refuse (409) au lieu d'écraser
    // son travail ; le navigateur recharge alors l'état et prévient l'utilisateur.
    $expectRev = (array_key_exists('rev', $st) && $st['rev'] !== null) ? (int) $st['rev'] : null;
    $curRev = (int) (setting('state_rev') ?? 0);
    if ($expectRev !== null && $expectRev !== $curRev) {
        out(['error' => 'stale_state', 'rev' => $curRev,
             'message' => 'Un autre consultant a enregistré entre-temps.'], 409);
    }

    ensure_crm_marketing_schema();
    // IMPORTANT : tout ce qui peut faire un ALTER TABLE doit tourner AVANT la
    // transaction. En MySQL, un ALTER provoque un COMMIT implicite : lancé au
    // milieu, il relâcherait le verrou FOR UPDATE et laisserait le DELETE +
    // ré-insertions s'exécuter hors transaction (perte de données possible si
    // une ligne échoue, et commit() final en erreur → faux 500/409 côté client).
    crm_ensure_stage_appt_date();
    ensure_followup_schema();
    $pdo = db();
    $pdo->beginTransaction();
    try {
        // Relecture de la révision sous verrou : deux enregistrements lancés à
        // la même seconde ont pu passer le contrôle ci-dessus tous les deux.
        // Ici, le second attend le premier et voit sa nouvelle valeur.
        $lock = $pdo->prepare('SELECT svalue FROM crm_settings WHERE skey = ? FOR UPDATE');
        $lock->execute(['state_rev']);
        $curRev = (int) ($lock->fetchColumn() ?: 0);
        if ($expectRev !== null && $expectRev !== $curRev) {
            $pdo->rollBack();
            out(['error' => 'stale_state', 'rev' => $curRev,
                 'message' => 'Un autre consultant a enregistré entre-temps.'], 409);
        }
        // Photo d'avant l'écriture : conserver les drapeaux d'étape qu'un vieux
        // navigateur n'enverrait pas, et repérer qui franchit la bascule.
        $flagsBefore = [];
        foreach ($pdo->query('SELECT position,is_bascule,awaits_candidate,triggers_dossier_notify,notify_email,notify_sms,notify_whatsapp,sms_body,remind_days,remind_email,remind_sms,remind_whatsapp,remind_subject,remind_body,attach_candidate_docs,attach_stage_files,attach_next_prep,owner_ids,jalons,delai_min,delai_unite,delai_depuis FROM crm_stages')->fetchAll() as $r) {
            $flagsBefore[(int) $r['position']] = $r;
        }
        $bascIdx = crm_bascule_idx();
        $statusBefore = [];   // clé d'identité (e-mail sinon nom) → ligne d'avant
        foreach ($pdo->query('SELECT email,name,stage_idx,person_status,converted_at,converted_by,opp_id,lang,localite,stage_dates,jalons_etat,formule FROM crm_candidates')->fetchAll() as $r) {
            $statusBefore[crm_person_key($r['email'] ?? '', $r['name'] ?? '')] = $r;
        }

        // Les fiches ne sont PLUS purgées : elles sont comparées puis mises à
        // jour une par une, et seules celles qui changent sont écrites. La
        // purge coûtait, à chaque enregistrement, la réécriture de toutes les
        // fiches et de toutes leurs annotations — quelques centaines de lignes
        // pour un seul mot corrigé. Les étapes et les zones, elles, tiennent en
        // quelques lignes : les réécrire d'un bloc reste le plus simple.
        $pdo->exec('SET FOREIGN_KEY_CHECKS=0');
        foreach (['crm_stage_docs', 'crm_stages', 'crm_zones'] as $t) {
            $pdo->exec("DELETE FROM $t");
        }
        $pdo->exec('SET FOREIGN_KEY_CHECKS=1');

        $insStage = $pdo->prepare('INSERT INTO crm_stages (position,name,blocking,email_subject,email_body,needs_appointment,appt_duration_min,appt_location,appt_date,duration_days,form_button,direct_link,attach_candidate_docs,attach_stage_files,attach_next_prep,fu_config,is_bascule,awaits_candidate,triggers_dossier_notify,notify_email,notify_sms,notify_whatsapp,sms_body,remind_days,remind_email,remind_sms,remind_whatsapp,remind_subject,remind_body,owner_ids,jalons,delai_min,delai_unite,delai_depuis) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $insDoc = $pdo->prepare('INSERT INTO crm_stage_docs (stage_id,position,name,required) VALUES (?,?,?,?)');
        foreach (($st['stages'] ?? []) as $i => $s) {
            $dur = (int) ($s['apptDurationMin'] ?? 60);
            if ($dur < 5) $dur = 5;
            if ($dur > 1440) $dur = 1440;
            $apptDate = (isset($s['apptDate']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $s['apptDate'])) ? (string) $s['apptDate'] : null;
            $insStage->execute([
                $i, (string) ($s['name'] ?? ''), !empty($s['blocking']) ? 1 : 0,
                (string) ($s['subject'] ?? ''), (string) ($s['body'] ?? ''),
                !empty($s['needsAppointment']) ? 1 : 0, $dur,
                isset($s['apptLocation']) && $s['apptLocation'] !== '' ? mb_substr((string) $s['apptLocation'], 0, 255) : null,
                $apptDate,
                isset($s['durationDays']) && (int) $s['durationDays'] > 0 ? min(365, (int) $s['durationDays']) : null,
                // Absent (ancien navigateur) = oui, comportement historique.
                array_key_exists('formButton', $s) ? (!empty($s['formButton']) ? 1 : 0) : 1,
                !empty($s['directLink']) ? 1 : 0,
                // Clé absente = on garde l'existant : un onglet périmé ne doit
                // pas rétablir des pièces jointes que le client vient de couper.
                !empty($s['attachCandidateDocs']) ? 1 : (array_key_exists('attachCandidateDocs', $s) ? 0 : (int) ($flagsBefore[$i]['attach_candidate_docs'] ?? 1)),
                !empty($s['attachStageFiles']) ? 1 : (array_key_exists('attachStageFiles', $s) ? 0 : (int) ($flagsBefore[$i]['attach_stage_files'] ?? 1)),
                !empty($s['attachNextPrep']) ? 1 : (array_key_exists('attachNextPrep', $s) ? 0 : (int) ($flagsBefore[$i]['attach_next_prep'] ?? 1)),
                (isset($s['fu']) && is_array($s['fu']) && $s['fu'] !== []) ? json_encode($s['fu'], JSON_UNESCAPED_UNICODE) : null,
                // Drapeaux du parcours. Un navigateur d'avant cette version ne
                // les envoie pas : on retombe alors sur l'état déjà en base
                // ($flagsBefore) au lieu de 0, sinon un simple enregistrement
                // depuis un onglet périmé effacerait la configuration.
                !empty($s['isBascule']) ? 1 : (array_key_exists('isBascule', $s) ? 0 : (int) ($flagsBefore[$i]['is_bascule'] ?? 0)),
                !empty($s['awaitsCandidate']) ? 1 : (array_key_exists('awaitsCandidate', $s) ? 0 : (int) ($flagsBefore[$i]['awaits_candidate'] ?? 0)),
                !empty($s['triggersDossierNotify']) ? 1 : (array_key_exists('triggersDossierNotify', $s) ? 0 : (int) ($flagsBefore[$i]['triggers_dossier_notify'] ?? 0)),
                // Canaux : même prudence — une clé absente conserve l'existant.
                !empty($s['notifyEmail']) ? 1 : (array_key_exists('notifyEmail', $s) ? 0 : (int) ($flagsBefore[$i]['notify_email'] ?? 1)),
                !empty($s['notifySms']) ? 1 : (array_key_exists('notifySms', $s) ? 0 : (int) ($flagsBefore[$i]['notify_sms'] ?? 0)),
                !empty($s['notifyWhatsapp']) ? 1 : (array_key_exists('notifyWhatsapp', $s) ? 0 : (int) ($flagsBefore[$i]['notify_whatsapp'] ?? 0)),
                array_key_exists('smsBody', $s) ? mb_substr((string) $s['smsBody'], 0, 1000) : (string) ($flagsBefore[$i]['sms_body'] ?? ''),
                // Rappel avant échéance : même règle de préservation.
                array_key_exists('remindDays', $s) ? max(0, min(365, (int) $s['remindDays'])) : (int) ($flagsBefore[$i]['remind_days'] ?? 0),
                !empty($s['remindEmail']) ? 1 : (array_key_exists('remindEmail', $s) ? 0 : (int) ($flagsBefore[$i]['remind_email'] ?? 1)),
                !empty($s['remindSms']) ? 1 : (array_key_exists('remindSms', $s) ? 0 : (int) ($flagsBefore[$i]['remind_sms'] ?? 0)),
                !empty($s['remindWhatsapp']) ? 1 : (array_key_exists('remindWhatsapp', $s) ? 0 : (int) ($flagsBefore[$i]['remind_whatsapp'] ?? 0)),
                array_key_exists('remindSubject', $s) ? mb_substr((string) $s['remindSubject'], 0, 255) : (string) ($flagsBefore[$i]['remind_subject'] ?? ''),
                array_key_exists('remindBody', $s) ? mb_substr((string) $s['remindBody'], 0, 4000) : (string) ($flagsBefore[$i]['remind_body'] ?? ''),
                // Qui s'en occupe : clé absente (onglet d'avant ce réglage) = on
                // garde l'existant ; [] = personne.
                array_key_exists('ownerIds', $s)
                    ? (($ids = crm_stage_owner_ids($s['ownerIds'])) ? json_encode($ids) : null)
                    : ($flagsBefore[$i]['owner_ids'] ?? null),
                // Cases à cocher et délai : clé absente = on garde l'existant.
                array_key_exists('jalons', $s)
                    ? (($jl = crm_stage_jalons($s['jalons'])) ? json_encode($jl, JSON_UNESCAPED_UNICODE) : null)
                    : ($flagsBefore[$i]['jalons'] ?? null),
                ...(array_key_exists('delaiMin', $s)
                    ? crm_stage_delai($s['delaiMin'], $s['delaiUnite'] ?? 'jours')
                    : [$flagsBefore[$i]['delai_min'] ?? null, (string) ($flagsBefore[$i]['delai_unite'] ?? 'jours')]),
                // Étape de départ du délai : une étape ANTÉRIEURE, sinon NULL (la précédente).
                array_key_exists('delaiDepuis', $s)
                    ? ((is_numeric($s['delaiDepuis']) && (int) $s['delaiDepuis'] >= 0 && (int) $s['delaiDepuis'] < $i) ? (int) $s['delaiDepuis'] : null)
                    : (isset($flagsBefore[$i]['delai_depuis']) && $flagsBefore[$i]['delai_depuis'] !== null ? (int) $flagsBefore[$i]['delai_depuis'] : null),
            ]);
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

        // created_at est réécrit explicitement : sans lui, la colonne
        // (DEFAULT CURRENT_TIMESTAMP) repartirait à « maintenant » à chaque
        // sauvegarde, faussant les filtres par période, le coût par lead et le
        // compteur « nouveaux candidats » de la PWA propriétaire.
        // Colonnes des fiches, dans l'ordre : sert à la fois à insérer, à
        // mettre à jour, et à comparer l'entrant à l'existant.
        $CC = ['position','name','email','zone','opp_id','stage_idx','waiting','updated_label','closed','closure_note','closure_reason','closed_date','first_name','last_name','phone','postal_code','lead_status','source','campaign_id','is_manual','notes_text','created_by','closed_stage_idx','closed_by','created_at','stage_changed_at','gender','age_bracket','priority','last_activity_at','auto_archived','person_status','converted_at','converted_by','lang','localite','stage_dates','jalons_etat','formule'];
        $insCand = $pdo->prepare('INSERT INTO crm_candidates (' . implode(',', $CC) . ') VALUES (' . implode(',', array_fill(0, count($CC), '?')) . ')');
        $updCand = $pdo->prepare('UPDATE crm_candidates SET ' . implode(', ', array_map(fn ($c) => $c . ' = ?', $CC)) . ' WHERE id = ?');
        // NULL et '' se ressemblent trop pour être comparés tels quels : on
        // normalise avant de décider qu'une fiche a changé.
        $norm = fn (array $vals) => implode('§', array_map(fn ($v) => $v === null ? '' : (string) $v, $vals));

        // L'existant, indexé par identité (e-mail sinon nom), avec la signature
        // de la fiche et celles de ses annotations et documents. Trois requêtes
        // au total — pas trois par fiche.
        $dejaLa = [];
        foreach ($pdo->query('SELECT * FROM crm_candidates')->fetchAll() as $r) {
            $dejaLa[crm_person_key((string) ($r['email'] ?? ''), (string) ($r['name'] ?? ''))] = [
                'id' => (int) $r['id'],
                'sig' => $norm(array_map(fn ($c) => $r[$c] ?? null, $CC)),
            ];
        }
        $notesSig = []; $docsSig = [];
        foreach ($pdo->query('SELECT candidate_id,position,body,is_private,author,date_label,stage_idx,starred,note_type,note_subtype FROM crm_notes ORDER BY candidate_id, position')->fetchAll() as $n) {
            $cidN = (int) $n['candidate_id']; unset($n['candidate_id']);
            $notesSig[$cidN] = ($notesSig[$cidN] ?? '') . $norm(array_values($n)) . '¤';
        }
        foreach ($pdo->query('SELECT candidate_id,stage_idx,doc_name,file_name,received FROM crm_candidate_docs ORDER BY candidate_id, stage_idx, doc_name')->fetchAll() as $d) {
            $cidD = (int) $d['candidate_id']; unset($d['candidate_id']);
            $docsSig[$cidD] = ($docsSig[$cidD] ?? '') . $norm(array_values($d)) . '¤';
        }
        $delNotes = $pdo->prepare('DELETE FROM crm_notes WHERE candidate_id = ?');
        $delDocs = $pdo->prepare('DELETE FROM crm_candidate_docs WHERE candidate_id = ?');
        $inchangees = 0;
        $insNote = $pdo->prepare('INSERT INTO crm_notes (candidate_id,position,body,is_private,author,date_label,stage_idx,starred,note_type,note_subtype) VALUES (?,?,?,?,?,?,?,?,?,?)');
        $insCDoc = $pdo->prepare('INSERT INTO crm_candidate_docs (candidate_id,stage_idx,doc_name,file_name,received) VALUES (?,?,?,?,?)');
        $conversions = [];   // fiches ayant franchi la bascule pendant cet enregistrement
        foreach (($st['candidates'] ?? []) as $i => $c) {
            $email = trim((string) ($c['email'] ?? ''));
            // ---- bascule contact → candidat, décidée ICI et nulle part ailleurs ----
            // Le navigateur envoie tout l'état d'un bloc ; il n'existe pas
            // d'action « avancer d'une étape » qu'on pourrait intercepter. On
            // compare donc l'étape entrante à celle d'avant la purge. Franchir
            // l'étape de bascule convertit ; revenir en arrière ne déconvertit
            // pas (on ne redevient pas un contact une fois appelé).
            $prev = $statusBefore[crm_person_key($email, (string) ($c['name'] ?? ''))] ?? null;
            $wasCandidat = $prev !== null && ((string) ($prev['person_status'] ?? 'contact')) === 'candidat';
            $nowIdx = (int) ($c['stageIdx'] ?? 0);
            $isCandidat = $wasCandidat || $nowIdx > $bascIdx;
            $convAt = (string) ($prev['converted_at'] ?? '');
            $convBy = (string) ($prev['converted_by'] ?? '');
            if ($isCandidat && !$wasCandidat) {
                $convAt = date('Y-m-d H:i:s');
                $convBy = mb_substr((string) ($actor['name'] ?? ($actor['email'] ?? '')), 0, 160);
                $conversions[] = ['name' => (string) ($c['name'] ?? ''), 'email' => $email, 'stageIdx' => $nowIdx];
            }
            $vals = [
                $i, (string) ($c['name'] ?? ''),
                isset($c['email']) && $c['email'] !== '' ? mb_substr((string) $c['email'], 0, 190) : null,
                (string) ($c['zone'] ?? ''),
                // Emplacement : un navigateur qui n'envoie pas la clé ne doit
                // PAS effacer le rattachement — on garde alors celui d'avant.
                // Envoyer oppId: null reste un effacement volontaire.
                array_key_exists('oppId', $c)
                    ? (($c['oppId'] === null || $c['oppId'] === '') ? null : (int) $c['oppId'])
                    : (isset($prev['opp_id']) && $prev['opp_id'] !== null ? (int) $prev['opp_id'] : null),
                (int) ($c['stageIdx'] ?? 0),
                !empty($c['waiting']) ? 1 : 0, (string) ($c['updated'] ?? ''),
                !empty($c['closed']) ? 1 : 0, (string) ($c['closureNote'] ?? ''),
                isset($c['closureReason']) && $c['closureReason'] !== '' ? mb_substr((string) $c['closureReason'], 0, 120) : null,
                (string) ($c['closedDate'] ?? ''),
                mb_substr((string) ($c['firstName'] ?? ''), 0, 120),
                mb_substr((string) ($c['lastName'] ?? ''), 0, 120),
                mb_substr((string) ($c['phone'] ?? ''), 0, 60),
                mb_substr((string) ($c['postalCode'] ?? ''), 0, 12),
                mb_substr((string) ($c['leadStatus'] ?? ''), 0, 60),
                mb_substr((string) ($c['source'] ?? ''), 0, 120),
                (isset($c['campaignId']) && $c['campaignId'] !== null && $c['campaignId'] !== '') ? (int) $c['campaignId'] : null,
                !empty($c['manual']) ? 1 : 0,
                isset($c['notesText']) && $c['notesText'] !== '' ? (string) $c['notesText'] : null,
                mb_substr((string) ($c['createdBy'] ?? ''), 0, 160),
                isset($c['closedStageIdx']) && $c['closedStageIdx'] !== null && $c['closedStageIdx'] !== '' ? (int) $c['closedStageIdx'] : null,
                mb_substr((string) ($c['closedBy'] ?? ''), 0, 160),
                crm_datetime_or_now($c['createdAt'] ?? null),   // conserve la date d'origine
                crm_datetime_or_null($c['stageChangedAt'] ?? null),
                in_array($c['gender'] ?? '', ['homme', 'femme'], true) ? (string) $c['gender'] : '',
                mb_substr((string) ($c['ageBracket'] ?? ''), 0, 10),
                in_array($c['priority'] ?? '', ['A', 'B', 'C', 'D'], true) ? (string) $c['priority'] : '',
                crm_datetime_or_null($c['lastActivityAt'] ?? null),
                !empty($c['autoArchived']) ? 1 : 0,
                $isCandidat ? 'candidat' : 'contact',
                $convAt !== '' ? $convAt : null,
                $convBy,
                // Langue : même règle que l'emplacement — clé absente = on garde
                // celle d'avant (posée peut-être par l'espace candidat ou la page
                // franchise), jamais un retour silencieux au français.
                array_key_exists('lang', $c) ? tr_lang($c['lang']) : tr_lang($prev['lang'] ?? 'fr'),
                // Localité : clé absente = celle d'avant (un onglet chargé avant
                // la colonne, ou la ville posée par un formulaire Meta).
                mb_substr(trim((string) (array_key_exists('localite', $c) ? ($c['localite'] ?? '') : ($prev['localite'] ?? ''))), 0, 80),
                // Dates des étapes et cases cochées : clé absente = on garde
                // l'existant (un onglet d'avant la feuille du parcours).
                array_key_exists('stageDates', $c) ? crm_json_etapes(crm_cand_stage_dates($c['stageDates'])) : ($prev['stage_dates'] ?? null),
                array_key_exists('jalons', $c) ? crm_json_etapes(crm_cand_jalons($c['jalons'])) : ($prev['jalons_etat'] ?? null),
                // Formule : clé absente = celle d'avant ; null = pas encore choisie.
                array_key_exists('formule', $c)
                    ? (in_array((int) ($c['formule'] ?? 0), [1, 2, 3], true) ? (int) $c['formule'] : null)
                    : (isset($prev['formule']) && $prev['formule'] !== null ? (int) $prev['formule'] : null),
            ];

            // Les annotations et documents entrants, mis en forme une fois :
            // ils servent à la comparaison ET à l'écriture.
            $notesIn = [];
            foreach (($c['notes'] ?? []) as $ni => $n) {
                $notesIn[] = [$ni, (string) ($n['text'] ?? ''), !empty($n['private']) ? 1 : 0, (string) ($n['author'] ?? ''), (string) ($n['date'] ?? ''), (isset($n['stageIdx']) && $n['stageIdx'] !== null && $n['stageIdx'] !== '') ? (int) $n['stageIdx'] : null, !empty($n['starred']) ? 1 : 0, isset($n['type']) && $n['type'] !== '' ? mb_substr((string) $n['type'], 0, 30) : null, isset($n['subType']) && $n['subType'] !== '' ? mb_substr((string) $n['subType'], 0, 30) : null];
            }
            $docsIn = [];
            foreach ((array) ($c['docState'] ?? []) as $key => $d) {
                if (!is_array($d) || empty($d['received'])) continue;
                $parts = explode('|', (string) $key, 2);
                $docsIn[] = [(int) ($parts[0] ?? 0), $parts[1] ?? '', (string) ($d['file'] ?? ''), 1];
            }
            // Même ordre que la lecture, sinon deux listes identiques
            // paraîtraient différentes.
            usort($docsIn, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
            $sigNotes = ''; foreach ($notesIn as $n) $sigNotes .= $norm($n) . '¤';
            $sigDocs = ''; foreach ($docsIn as $d) $sigDocs .= $norm($d) . '¤';

            $vu = $dejaLa[crm_person_key($email, (string) ($c['name'] ?? ''))] ?? null;
            if ($vu !== null) {
                $cid = $vu['id'];
                $memeFiche = $vu['sig'] === $norm($vals);
                $memesNotes = ($notesSig[$cid] ?? '') === $sigNotes;
                $memesDocs = ($docsSig[$cid] ?? '') === $sigDocs;
                // Rien n'a bougé : on ne touche pas la ligne. C'est le cas de
                // l'immense majorité des fiches à chaque enregistrement.
                if ($memeFiche && $memesNotes && $memesDocs) { $inchangees++; continue; }
                if (!$memeFiche) { $updCand->execute([...$vals, $cid]); }
                if (!$memesNotes) {
                    $delNotes->execute([$cid]);
                    foreach ($notesIn as $n) $insNote->execute([$cid, ...$n]);
                }
                if (!$memesDocs) {
                    $delDocs->execute([$cid]);
                    foreach ($docsIn as $d) $insCDoc->execute([$cid, ...$d]);
                }
                continue;
            }
            $insCand->execute($vals);
            $cid = (int) $pdo->lastInsertId();
            foreach ($notesIn as $n) $insNote->execute([$cid, ...$n]);
            foreach ($docsIn as $d) $insCDoc->execute([$cid, ...$d]);
        }

        // Les fiches arrivées pendant que l'onglet était ouvert (formulaire du
        // site, saisie d'un autre consultant) ne sont plus effacées puis
        // remises : elles n'ont simplement pas été touchées. Rien à restaurer,
        // et leurs identifiants ne changent plus à chaque enregistrement.
        // Nouvelle révision, dans la même transaction que l'écriture : deux
        // enregistrements simultanés ne peuvent pas produire la même valeur.
        $newRev = $curRev + 1;
        setting_put('state_rev', (string) $newRev);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    // Un parcours qui vient d'être arrêté traîne ses rappels ouverts : on les
    // referme et on resynchronise Google Agenda, sinon la ligne survivrait au
    // candidat. Hors transaction : un échec ici ne doit pas perdre l'état.
    reminders_close_for_closed();
    // Bascules acquises : tracées une fois l'écriture confirmée, jamais avant —
    // un rollback ne doit pas laisser d'événement mentant sur l'état réel.
    foreach ($conversions as $cv) {
        audit_log('candidate_converted', 'candidate', $cv['name'],
            ['email' => $cv['email'], 'stageIdx' => $cv['stageIdx'], 'from' => 'contact', 'to' => 'candidat'], $actor);
    }
    return $newRev;
}

/**
 * Referme les rappels des candidats hors course. Appelé après chaque écriture
 * d'état : c'est le seul point par lequel un arrêt de parcours passe, quel que
 * soit l'écran d'où il vient.
 */
function reminders_close_for_closed(): void
{
    ensure_reminders_schema();
    try {
        $n = db()->exec("UPDATE crm_reminders r
              JOIN crm_candidates c ON c.name = r.candidate
               SET r.status = 'annule', r.done_at = NOW()
             WHERE r.status = 'ouvert' AND c.closed = 1");
        if ((int) $n > 0) reminders_gcal_sync();
    } catch (Throwable $e) { /* table absente / droits : la file reste filtrée à la lecture */ }
}
