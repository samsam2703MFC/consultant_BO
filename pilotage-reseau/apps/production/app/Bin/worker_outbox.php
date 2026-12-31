#!/usr/bin/env php
<?php
declare(strict_types=1);
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', 0);
require_once __DIR__ . '/../public/vendor/autoload.php';

use Dotenv\Dotenv;
use Aws\S3\S3Client;

// [446] File « boutiques des franchisés » (table outbox) : proforma.upload (PDF → S3), proforma.notify (boutique avertie,
// bucket et clé du PDF), complaint.update (réponse à une réclamation). Lancé par cron toutes les 5 minutes (deploy/server.sh,
// avec la récupération des commandes). Conditions :
//  - interrupteur des envois automatiques (Ustawienia › Parametry, system.auto_send) : à 0, rien ne part ;
//  - cet ERP s'occupe des boutiques (shops.collector, App\Core\ShopCollector) ;
//  - un seul passage à la fois (verrou MySQL nommé), et un verrou par travail (OutboxJobLease) : un travail resté
//    « processing » plus de 15 minutes et que plus personne ne tient (passage coupé) repart en file ; celui qui était en cours
//    compte une tentative, à la huitième il passe en erreur (Stan wysyłek) ;
//  - une décision de réclamation remplacée par une plus récente est classée sans être envoyée ; un message impossible à
//    envoyer (données incomplètes) passe en erreur tout de suite. Envoi : ComplaintCollectorService::deliverQueued ;
//  - clés S3 (.env AWS_* ou erp_cles : aws_access_key_id, aws_secret_access_key, aws_s3_bucket, aws_region) absentes :
//    les proformas attendent dans la file (aucune tentative perdue), les autres envois partent.
// « --inspect » : état de la file, lecture seule, rien n'est envoyé.
// Journal : sortie standard (journal du cron). Aucune clé n'est écrite au journal.

// ─── Config ─────────────────────────────────────────────────────────────────────
if (is_file(__DIR__ . '/../.env')) Dotenv::createImmutable(__DIR__ . '/../')->safeLoad();

const BATCH_SIZE = 50;         // ile rekordów na przebieg
const MAX_ATTEMPTS = App\Repositories\Communication\SendStatusRepository::FRANCHISE_ATTEMPTS; // po tylu próbach oznaczamy jako "dead"
const DEFAULT_BACKOFF = [240, 900, 3600, 10800, 21600, 43200, 86400]; // sek: 4 min, 15 min, 1 h, 3 h, 6 h, 12 h, 24 h (razem ok. 46 h)
const S3_TYPES = ['proforma.upload'];
const COMPLAINT_TYPES = ['complaint.update'];
const STALE_MINUTES = 15;

$workerId = 'outbox-worker-' . getmypid() . '-' . bin2hex(random_bytes(8)); // le numéro de processus se répète d'un docker exec à l'autre

// ─── Infra init ─────────────────────────────────────────────────────────────────
$pdo = app_service(PDO::class);
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$lease = new App\Services\Utils\OutboxJobLease($pdo);
if (($argv[1] ?? '') === '--inspect') {
    echo json_encode($lease->inspect(), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . PHP_EOL;
    exit(0);
}
if (($argv[1] ?? '') !== '') {
    fwrite(STDERR, "Nieznany argument (dozwolony: --inspect)\n");
    exit(1);
}
if (App\Core\AutoSend::skip('worker_outbox') || App\Core\ShopCollector::skip('worker_outbox', $pdo)) exit(0);
if ((int) $pdo->query("SELECT GET_LOCK('erp_outbox_worker', 0)")->fetchColumn() !== 1) exit(0);

// Passage précédent coupé en plein travail : ses travaux reprennent.
$recovered = $lease->recoverExpired(STALE_MINUTES, MAX_ATTEMPTS);
if ($recovered > 0) logMsg("{$recovered} job(s) left by an interrupted pass recovered");

$storage = App\Services\Document\ProformaStorageConfig::resolve($pdo);
$s3 = $storage === null ? null : new S3Client([
    'version' => 'latest',
    'region' => $storage['region'],
    'credentials' => ['key' => $storage['key'], 'secret' => $storage['secret']],
]);
if ($storage === null) {
    $waiting = (int) $pdo->query("SELECT COUNT(*) FROM outbox WHERE status = 'pending' AND type IN ('" . implode("','", S3_TYPES) . "')")->fetchColumn();
    if ($waiting > 0) logMsg("S3 not configured (erp_cles aws_* or .env AWS_*): {$waiting} proforma upload(s) waiting");
}

$proformaService = app_service('App\Services\Document\ProformaService');
$proformaRepo = app_service('App\Repositories\Document\Proforma\ProformaRepository');
$complaintSender = app_service('App\Services\Client\Complaint\ComplaintCollectorService');

// ─── Run one batch and exit ─────────────────────────────────────────────────────
// Décisions des réclamations d'abord (le stockage des PDF peut être lent), notées dans l'historique des synchronisations
// seulement quand il y en a.
if ((int) $pdo->query("SELECT COUNT(*) FROM outbox WHERE status = 'pending' AND next_try_at <= NOW() AND type IN ('" . implode("','", COMPLAINT_TYPES) . "')")->fetchColumn() > 0) {
    (new App\Services\Cron\CronRunService($pdo))->track('complaint_decisions_export', static function () use ($pdo, $lease, $workerId): array {
        $report = ['processed' => 0, 'sent' => 0, 'retried' => 0, 'failed' => 0, 'paused' => 0];
        foreach (lockBatch($pdo, BATCH_SIZE, $workerId, [], COMPLAINT_TYPES) as $job) {
            $outcome = runJob($pdo, $lease, $job, $workerId);
            $report['processed']++;
            if (isset($report[$outcome])) $report[$outcome]++;
        }
        return $report;
    });
}
foreach (lockBatch($pdo, BATCH_SIZE, $workerId, array_merge(COMPLAINT_TYPES, $storage === null ? S3_TYPES : [])) as $job) {
    runJob($pdo, $lease, $job, $workerId);
}
$pdo->query("SELECT RELEASE_LOCK('erp_outbox_worker')");
exit(0);

// ─── Logic ─────────────────────────────────────────────────────────────────────

/** Un travail sous son verrou : sent, retried, failed, paused, superseded, cancelled (proforma annulée), ou busy
 *  (tenu par un autre programme). */
function runJob(PDO $pdo, App\Services\Utils\OutboxJobLease $lease, array $job, string $workerId): string
{
    $outcome = 'busy';
    $lease->run((int) $job['id'], $workerId, function (string $owner) use ($pdo, $job, &$outcome): void {
        try {
            $void = cancelledProforma($pdo, $job);
            if ($void !== null) {
                markCancelled($pdo, (int) $job['id'], $void, $owner);
                $outcome = 'cancelled';
                return;
            }
            processJob($job);
            markDone($pdo, (int) $job['id'], $owner);
            $outcome = 'sent';
        } catch (Throwable $e) {
            $outcome = scheduleRetry($pdo, $job, $e, $owner);
        }
    });
    return $outcome;
}

function processJob(array $job): void
{
    global $s3, $storage, $proformaService, $proformaRepo, $complaintSender;

    $type = $job['type'];
    $payload = json_decode((string)$job['payload_json'], true, 512, JSON_THROW_ON_ERROR);

    switch ($type) {
        case 'proforma.upload':
        {
            // 1) wygeneruj bytes PDF
            $uuid = $payload['proforma_uuid'];
            $tenant = $payload['franchisee_code'];
            $orderKey = $payload['order_key'];
            $s3Key = $payload['s3_key'];

            $pdfBytes = $proformaService->generateDocumentPDFBytesByUuid($uuid)['file_string'];
            if (strncmp($pdfBytes, '%PDF', 4) !== 0) {
                $trimmed = ltrim($pdfBytes);
                if (strncmp($trimmed, '%PDF', 4) === 0) {
                    $pdfBytes = $trimmed;
                }
            }

            $sha256Hex = hash('sha256', $pdfBytes);
            $contentMd5 = base64_encode(md5($pdfBytes, true));
            $tags = http_build_query(['tenant' => $tenant, 'order_key' => $orderKey]);

            // 2) upload do S3
            $bucket = $storage['bucket'];
            try {
                $s3->putObject([
                    'Bucket' => $bucket,
                    'Key' => $s3Key,
                    'Body' => $pdfBytes,
                    'ContentType' => 'application/pdf',
                    'ContentMD5' => $contentMd5,
                    'ServerSideEncryption' => 'AES256',
                    'Tagging' => $tags,
                ]);
            } catch (\Aws\Exception\AwsException $e) {
                logMsg('S3 error: ' . $e->getAwsErrorMessage());
                throw $e;
            }

            // 3) zapisz metadane PDF w DB
            $proformaRepo->update($uuid, [
                's3_bucket' => $bucket,
                's3_key' => $s3Key,
                'checksum_sha256' => $sha256Hex,
                'size_bytes' => strlen($pdfBytes),
            ], 'uuid');

            // 4) dodaj następne zadanie: notify
            addJobOutbox('proforma.notify', $payload + [
                    's3_bucket' => $bucket,
                    'checksum_sha256' => $sha256Hex,
                    'size_bytes' => strlen($pdfBytes),
                ], App\Repositories\Utils\OutboxRepository::dedupKey($payload['order_key'] . '|' . $uuid . '|notify'));

            logMsg("Uploaded proforma to S3: $s3Key, sha256=$sha256Hex");
            break;
        }

        case 'proforma.notify':
        {
            $payload = array_change_key_case($payload, CASE_LOWER);

            $body = json_encode([
                'shop_uid' => $payload['franchisee_uid'],
                'franchisee_code' => $payload['franchisee_code'],
                'order_key' => $payload['order_key'],
                'proforma_uuid' => $payload['proforma_uuid'],
                's3_bucket' => $payload['s3_bucket'] ?? ($storage['bucket'] ?? ''),
                's3_key' => $payload['s3_key'],
                'checksum_sha256' => $payload['checksum_sha256'],
                'size_bytes' => $payload['size_bytes'],
                'issued_at' => gmdate('c'),
            ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            $sig = hash_hmac('sha256', $body, hex2bin($payload['secret']));

            $headers = [
                'Idempotency-Key: ' . $payload['order_key'] . '|' . $payload['proforma_uuid'],
                'X-Shop-Uid: ' . $payload['franchisee_uid'],
                'X-Signature: ' . $sig
            ];

            $ok = httpPostJson($payload['callback_url'], $body, $headers);
            if (!$ok) {
                throw new RuntimeException('callback_failed');
            } else {
                // Sklep już potwierdził : błąd zapisu u nas nie może wysłać mu tego samego drugi raz.
                try {
                    $proformaRepo->markNotified($payload['proforma_uuid']);
                } catch (Throwable $e) {
                    logMsg("Proforma " . $payload['proforma_uuid'] . " accepted by the shop but not marked here: " . $e->getMessage());
                }
                logMsg("Notified franchise for order " . $payload['order_key'] . " proforma " . $payload['proforma_uuid']);
            }

            break;
        }

        case 'complaint.update':
            $complaintSender->deliverQueued((int) $job['id'], is_array($payload) ? $payload : []);
            logMsg("Complaint decision delivered, job {$job['id']}");
            break;

        default:
            throw new RuntimeException('unknown job type: ' . $type);
    }
}

// ─── Outbox DB helpers ─────────────────────────────────────────────────────────

function lockBatch(PDO $pdo, int $limit, string $workerId, array $skipTypes = [], array $onlyTypes = []): array
{
    // 1) Zajmij paczkę zadań atomowo ([446] sans les types en attente de configuration, ex. S3)
    $list = fn(array $types): string => "('" . implode("','", array_map(fn($t) => preg_replace('/[^a-z._]/', '', $t), $types)) . "')";
    $skip = ($skipTypes ? ' AND type NOT IN ' . $list($skipTypes) : '') . ($onlyTypes ? ' AND type IN ' . $list($onlyTypes) : '');
    $stmt = $pdo->prepare("
        UPDATE outbox
           SET status='processing',
               locked_at=NOW(),
               locked_by=:w
         WHERE status='pending'
           AND next_try_at <= NOW(){$skip}
         ORDER BY next_try_at ASC, id ASC
         LIMIT :lim
    ");
    $stmt->bindValue(':w', $workerId, PDO::PARAM_STR);
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();

    // 2) Pobierz właśnie zajęte
    $stmt = $pdo->prepare("
        SELECT id, type, payload_json, attempts
          FROM outbox
         WHERE status='processing' AND locked_by=:w
         ORDER BY locked_at ASC, id ASC
         LIMIT :lim
    ");
    $stmt->bindValue(':w', $workerId, PDO::PARAM_STR);
    $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

/** Proforma anulowana po wejściu do kolejki : sklep nie może jej dostać (raison), null = wysyłamy. */
function cancelledProforma(PDO $pdo, array $job): ?string
{
    if (!in_array($job['type'], ['proforma.upload', 'proforma.notify'], true)) return null;
    $payload = array_change_key_case((array) json_decode((string) $job['payload_json'], true), CASE_LOWER);
    $stmt = $pdo->prepare('SELECT status FROM document_proforma WHERE uuid = ?');
    $stmt->execute([(string) ($payload['proforma_uuid'] ?? '')]);
    return strtolower(trim((string) $stmt->fetchColumn())) === 'cancelled' ? 'Proforma anulowana — nie wysłano do sklepu.' : null;
}

function markCancelled(PDO $pdo, int $id, string $why, string $owner): void
{
    $pdo->prepare("UPDATE outbox SET status='cancelled', last_error=?, locked_at=NULL, locked_by=NULL, updated_at=NOW() WHERE id=? AND status='processing' AND locked_by=?")
        ->execute([$why, $id, $owner]);
    logMsg("Job $id cancelled: $why");
}

/** $owner : celui qui tient le travail ; repris par un autre entre-temps, il ne change plus rien. */
function markDone(PDO $pdo, int $id, string $owner): void
{
    $pdo->prepare("UPDATE outbox SET status='done', locked_at=NULL, locked_by=NULL, updated_at=NOW() WHERE id=? AND status='processing' AND locked_by=?")
        ->execute([$id, $owner]);
}

/** Suite d'un échec : retried, failed (erreur visible), paused (pas de tentative comptée), superseded (classé). */
function scheduleRetry(PDO $pdo, array $job, Throwable $e, string $owner): string
{
    $error = mb_substr($e->getMessage(), 0, 1000);
    if ($job['type'] === 'complaint.update') {
        // Réclamations : un code seulement, le détail pour l'utilisateur est sur la réclamation (n_complaint_shop_sync).
        if ($e instanceof JsonException) $error = 'INVALID_COMPLAINT_UPDATE';
        elseif ($e instanceof PDOException || !preg_match('/^[A-Za-z][A-Za-z0-9_]{2,80}$/D', $error)) $error = 'OUTBOX_PROCESSING_FAILED';
    }
    $paused = $error === 'complaint_delivery_paused';
    $attempts = (int) $job['attempts'] + ($paused || $error === 'SUPERSEDED_COMPLAINT_UPDATE' ? 0 : 1);
    [$status, $outcome] = match (true) {
        $error === 'SUPERSEDED_COMPLAINT_UPDATE' => ['done', 'superseded'],
        $paused => ['pending', 'paused'],
        // Une réclamation dont le message ne passera jamais n'est pas renvoyée huit fois.
        $attempts >= MAX_ATTEMPTS || ($job['type'] === 'complaint.update' && ($e instanceof DomainException || $e instanceof JsonException)) => ['dead', 'failed'],
        default => ['pending', 'retried'],
    };
    $delay = $status !== 'pending' ? 0 : ($paused ? 60 : backoffSeconds($attempts));

    $pdo->prepare("
        UPDATE outbox
           SET status=:s,
               attempts=:a,
               next_try_at=TIMESTAMPADD(SECOND, :d, NOW()),
               last_error=:err,
               locked_at=NULL,
               locked_by=NULL,
               updated_at=NOW()
         WHERE id=:id AND status='processing' AND locked_by=:w
    ")->execute([':s' => $status, ':a' => $attempts, ':d' => $delay, ':err' => $error, ':id' => $job['id'], ':w' => $owner]);

    logMsg("Job {$job['id']} {$outcome}, attempts {$attempts}" . ($status === 'pending' ? ", next in {$delay} s" : '') . ": {$error}");
    return $outcome;
}

function addJobOutbox(string $type, array $payload, string $dedupKey = null): void
{
    global $pdo;
    $stmt = $pdo->prepare("
        INSERT INTO outbox (type, payload_json, dedup_key)
        VALUES (:t, :p, :d)
        ON DUPLICATE KEY UPDATE updated_at=VALUES(updated_at)
    ");
    $stmt->execute([
        ':t' => $type,
        ':p' => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ':d' => $dedupKey,
    ]);
}

// ─── Utils ─────────────────────────────────────────────────────────────────────

function backoffSeconds(int $attempts): int
{
    $sec = DEFAULT_BACKOFF[min($attempts, count(DEFAULT_BACKOFF)) - 1];
    return $sec + random_int(0, (int) round($sec * 0.2));
}

function httpPostJson(string $url, string $jsonBody, array $headers): bool
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => array_merge(['Content-Type: application/json'], $headers),
        CURLOPT_POSTFIELDS => $jsonBody,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 60,
    ]);

    $result = curl_exec($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $errNo = curl_errno($ch);
    $errMsg = curl_error($ch);
    curl_close($ch);

    if ($errNo !== 0) {
        logMsg("HTTP error: $errMsg");
        return false;
    }
    if (!in_array($httpCode, [200, 201, 202, 204], true)) {
        logMsg("HTTP non-2xx ($httpCode)"); // ni adresse ni réponse de la boutique au journal
        return false;
    }
    return true;
}

function logMsg(string $msg): void
{
    global $workerId;
    // [446] Journal du cron (sortie standard) : le dossier Bin/ n'est pas inscriptible par www-data.
    echo date('Y-m-d H:i:s') . " [$workerId] $msg\n";
}

/**
 * Zamiennik DI: podłącz swoje serwisy z aplikacji.
 * Np. jeśli używasz własnego kontenera, pobierz z niego.
 * Tymczasowo można zaimplementować klasy proxy korzystające z Twoich istniejących serwisów.
 */
function app_service(string $name)
{
    static $container;

    if ($container === null) {
        $container = require __DIR__ . '/../App/Core/bootstrap.php';
    }

    if (!$container->has($name)) {
        throw new RuntimeException("Serwis $name nie jest zarejestrowany w kontenerze.");
    }

    return $container->get($name);
}
