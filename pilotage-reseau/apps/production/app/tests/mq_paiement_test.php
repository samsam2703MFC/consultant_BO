<?php
declare(strict_types=1);
/*
 * [462] A-18 (maquette 5_paiement) : « opłacona » à un seul endroit, un seul enregistrement (ProformaPaidService).
 *
 * Sur base jetable (tables minimales) :
 *   1. Przypomnienia płatności, « Oznacz jako opłacone » en lot : le résultat en base (proformas, pozycje, commandes,
 *      wpłaty de Płatności dnia, messages, SMS) est identique à l'ancien chemin (boucle ProformaService::markPaid de
 *      PaymentReminderController avant [462]) sur les mêmes données : issued, archived, statut NULL → paid ; déjà payée,
 *      anulowana, sans pozycje, inexistante → inchangées. Seul ajout : le journal n_prod_audit_log (kto, skąd).
 *   2. Idempotence : relancer ne change rien (ni statut ni journal).
 *   3. Verrou : une proforma verrouillée par une autre connexion n'est pas marquée deux fois (attente, puis « déjà payée »).
 *   4. /client-orders (l'ancien interrupteur, gardé pour qui ne voit pas Przypomnienia) : l'ancien OrderPaymentService
 *      (git HEAD avant [462], chargé tel quel sous un autre namespace) et le nouveau donnent la même base pour
 *      « opłacona », « cofnij », gratis, sans proforma ; le nouveau journalise.
 *   5. État de la colonne Płatność (paymentStates) : opłacona, przypomnienie n/5, po terminie n dni (termin du client,
 *      sinon liquidity.client_terms_days), archiwalna.
 *   6. Contrats des vues : plus d'interrupteur ni de « Wyślij ponownie » hors repli, lien vers Przypomnienia, une seule
 *      action principale « Oznacz jako opłacone (n) » avec confirmation.
 * Aucun e-mail ni SMS : transports remplacés par des faux qui échouent s'ils sont appelés.
 *
 *   php -d auto_prepend_file=<autoload> tests/mq_paiement_test.php
 * Base : TFB_TEST_DSN (défaut mysql:unix_socket=/run/mysqld/mysqld.sock), TFB_TEST_USER (root), TFB_TEST_PASS (vide).
 */
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Core\Api\Workshop\WorkshopConfig;
use App\Exceptions\CustomException;
use App\Services\Client\Order\OrderPaymentService;
use App\Services\Document\ProformaPaidService;
use App\Services\Document\ProformaService;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail): void {
    echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n";
    if (!$ok) $fail++;
};

// --- 6. Contrats des vues (sans base) ------------------------------------------------------------------------------
$src = fn(string $f) => (string) file_get_contents(__DIR__ . '/../' . $f);
$ov = $src('App/Views/client/order/overview.view.php');
$legacyAt = strpos($ov, '<?php elseif (!$payLegacy): ?>');
$legacyElse = strpos($ov, '<div class="at-pay">');
$check($legacyAt !== false && $legacyElse !== false && $legacyAt < $legacyElse && substr_count($ov, 'data-paid-toggle="') === 1 && substr_count($ov, 'data-remind="') === 1,
    '/client-orders : interrupteur et « Wyślij ponownie » seulement dans la branche de repli ($payLegacy)');
$check(str_contains($ov, "\$payLegacy  = empty(\$remindersPage) || !empty(\$payState['archived'])"), 'repli : sans accès à Przypomnienia płatności, ou proforma archiwalna (hors liste)');
$check(str_contains($ov, '>Opłacona</span>') && str_contains($ov, 'Nieopłacona · przypomnienie <?= $payLevel ?>/5') && str_contains($ov, 'Nieopłacona · po terminie <?= $payOver ?>')
    && str_contains($ov, '/communication/payment-reminders?proforma=') && substr_count($ov, 'Proforma nieaktualna') === 1, 'pastilles en mots + lien vers Przypomnienia płatności ; « nieaktualna » une fois');
$check(str_contains($ov, 'data-unpay=') && str_contains($ov, 'data-at-confirm="Cofnąć « opłacona »'), '« Cofnij » (ancien geste de l\'interrupteur) gardé dans « ⋯ », avec confirmation');
$rem = $src('App/Views/communication/reminder.view.php');
$check(substr_count($rem, 'btn btn-primary') === 1 && str_contains($rem, 'Oznacz jako opłacone (<span id="mark-paid-count">') && str_contains($rem, 'askPaid(') && str_contains($rem, 'Wyślij przypomnienie')
    && !str_contains($rem, "btn-primary' : 'btn-outline-primary'"), 'Przypomnienia : une action principale « Oznacz jako opłacone (n) » confirmée, plus de primaire par ligne');
$check(str_contains($rem, 'reminder-proforma') && substr_count($rem, 'role="button" tabindex="0"') === 5 && str_contains($rem, "get('proforma')"), 'niveaux 1–5 gardés (menu « ⋯ »), en-têtes triables, ?proforma= coche la ligne');
$ctl = $src('App/Controllers/Web/Communication/PaymentReminderController.php');
$check(str_contains($ctl, "->markPaid(\$ids, \$id ? (int) \$id : null, 'payment_reminders', ") && !str_contains($ctl, 'ProformaService'), 'Przypomnienia → ProformaPaidService');
$check(str_contains($src('App/Controllers/Web/Document/ProformaController.php'), "->markOne((int) \$id, \$userId ? (int) \$userId : null, 'proforma_documents', \$close)"), '/proforma-documents/{id}/paid (Do obsłużenia, frise, liste des proformas) → même service');
$check(str_contains($src('App/Controllers/Web/Client/Order/OrderController.php'), "if (!is_bool(\$paid))"), 'interrupteur : sans « paid » explicite, rien n\'est décoché (avant : champ absent = « nieopłacona »)');

// --- Base jetable --------------------------------------------------------------------------------------------------
$dsn = getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock';
$user = getenv('TFB_TEST_USER') ?: 'root';
$pass = getenv('TFB_TEST_PASS') ?: '';
$db = 'erp_mq_paiement_test';
try {
    $pdo = new PDO($dsn . ';charset=utf8mb4', $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) {
    echo "mq_paiement_test: PARTIAL (bez bazy : {$e->getMessage()})\n";
    exit($fail ? 1 : 0);
}

$today = date('Y-m-d');
$ago = fn(int $d) => date('Y-m-d', strtotime("-{$d} days"));
$fixture = function () use ($pdo, $db, $ago): void {
    $pdo->exec("DROP DATABASE IF EXISTS {$db}");
    $pdo->exec("CREATE DATABASE {$db} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
    $pdo->exec("USE {$db}");
    foreach ([
        "CREATE TABLE customer (id INT PRIMARY KEY, company VARCHAR(120), phone_head VARCHAR(40) NULL, phone_alt VARCHAR(40) NULL, communication_lang VARCHAR(5) NULL,
            default_currency VARCHAR(3) NULL, payment_termin INT NULL)",
        "CREATE TABLE document_proforma (id INT PRIMARY KEY, doc_num VARCHAR(40), id_customer INT, established_date DATE NULL, status VARCHAR(20) NULL, uuid VARCHAR(40) NULL,
            is_sent_to_client TINYINT NULL)",
        "CREATE TABLE document_proforma_product (id INT AUTO_INCREMENT PRIMARY KEY, id_proforma INT, id_product INT NULL, product_name VARCHAR(80), quantity DECIMAL(10,2), total_price_net DECIMAL(12,2))",
        "CREATE TABLE final_product (id INT PRIMARY KEY, id_category INT NULL)",
        "CREATE TABLE category_product (id INT PRIMARY KEY, name VARCHAR(80))",
        "CREATE TABLE customer_order (id INT PRIMARY KEY, id_customer INT, id_proforma INT NULL, is_freebie TINYINT DEFAULT 0)",
        "CREATE TABLE n_proforma_payment (id INT AUTO_INCREMENT PRIMARY KEY, id_proforma INT NOT NULL, paid_on DATE NOT NULL, amount DECIMAL(12,2) NULL, recorded_by INT NULL,
            recorded_at DATETIME NOT NULL, cancelled_at DATETIME NULL, cancelled_by INT NULL, request_key VARCHAR(40) NULL, KEY (id_proforma), UNIQUE KEY (request_key, id_proforma))",
        "CREATE TABLE communication_message (id INT AUTO_INCREMENT PRIMARY KEY, id_customer INT NULL, id_proforma INT NULL, message_type VARCHAR(60), status VARCHAR(20), created_by VARCHAR(60) NULL,
            created_at DATETIME NOT NULL, error_message TEXT NULL, locked_at DATETIME NULL, locked_by VARCHAR(80) NULL, attempts INT NOT NULL DEFAULT 0)",
        "CREATE TABLE n_proforma_sms (id INT AUTO_INCREMENT PRIMARY KEY, id_proforma INT, id_order INT, recipient VARCHAR(40), language VARCHAR(5), body VARCHAR(400), status VARCHAR(20),
            provider VARCHAR(40), error VARCHAR(255) NULL, created_by VARCHAR(60), created_at DATETIME DEFAULT CURRENT_TIMESTAMP)",
        "CREATE TABLE erp_company_data (id INT PRIMARY KEY, proforma_company_name VARCHAR(120))",
        "CREATE TABLE n_prod_param (code VARCHAR(64) PRIMARY KEY, value TEXT NOT NULL)",
        // Structure de docs/db/n_schema.sql (journal commun du module).
        "CREATE TABLE n_prod_audit_log (id BIGINT AUTO_INCREMENT PRIMARY KEY, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, id_user INT NULL, action VARCHAR(32) NOT NULL,
            entity VARCHAR(64) NOT NULL, entity_id VARCHAR(64) NULL, before_json LONGTEXT NULL CHECK (json_valid(before_json)), after_json LONGTEXT NULL CHECK (json_valid(after_json)), request_id CHAR(32) NULL)",
    ] as $sql) $pdo->exec($sql);
    $pdo->exec("INSERT INTO customer (id, company, phone_head, communication_lang, default_currency, payment_termin) VALUES
        (1, 'Bistro B', '+32 470 00 00 01', 'fr', 'EUR', 14), (2, 'Sklep C', NULL, 'pl', 'EUR', NULL)");
    $pdo->exec("INSERT INTO document_proforma (id, doc_num, id_customer, established_date, status, uuid) VALUES
        (1, 'PF-1', 1, '{$ago(20)}', 'issued', 'u1'), (2, 'PF-2', 1, '{$ago(40)}', 'paid', 'u2'), (3, 'PF-3', 2, '{$ago(10)}', 'cancelled', 'u3'),
        (4, 'PF-4', 2, '{$ago(5)}', 'issued', 'u4'), (5, 'PF-5', 2, '{$ago(120)}', 'archived', 'u5'), (6, 'PF-6', 2, '{$ago(3)}', NULL, 'u6'),
        (7, 'PF-7', 2, '{$ago(18)}', ' Issued ', 'u7'), (8, 'PF-8', 1, '{$ago(2)}', 'issued', 'u8')");
    // PF-4 sans pozycje ; les autres avec.
    $pdo->exec("INSERT INTO document_proforma_product (id_proforma, id_product, product_name, quantity, total_price_net) VALUES
        (1, 10, 'Bagietka', 10, 150.00), (1, 11, 'Croissant', 2, 46.95), (2, 10, 'Bagietka', 1, 15.00), (3, 10, 'Bagietka', 1, 15.00),
        (5, 10, 'Bagietka', 3, 45.00), (6, 11, 'Croissant', 1, 23.48), (7, 10, 'Bagietka', 2, 30.00), (8, 10, 'Bagietka', 1, 15.00)");
    $pdo->exec("INSERT INTO final_product (id, id_category) VALUES (10, 1), (11, 1)");
    $pdo->exec("INSERT INTO category_product (id, name) VALUES (1, 'Pieczywo')");
    $pdo->exec("INSERT INTO customer_order (id, id_customer, id_proforma, is_freebie) VALUES (101, 1, 1, 0), (102, 1, 2, 0), (103, 2, 3, 0), (104, 2, NULL, 0), (105, 2, 6, 1), (106, 1, 8, 0)");
    // Wpłata déjà enregistrée dans Płatności dnia pour PF-2 ; rappels : PF-1 niveau 2 envoyé, un rappel en file pour PF-7.
    $pdo->exec("INSERT INTO n_proforma_payment (id_proforma, paid_on, amount, recorded_by, recorded_at) VALUES (2, '{$ago(3)}', 15.00, 7, '{$ago(3)} 10:00:00')");
    $pdo->exec("INSERT INTO communication_message (id_customer, id_proforma, message_type, status, created_by, created_at) VALUES
        (1, 1, 'proforma_reminder_1', 'sent', 'u:7', '{$ago(14)} 09:00:00'), (1, 1, 'proforma_reminder_2', 'sent', 'u:7', '{$ago(10)} 09:00:00'),
        (2, 7, 'proforma_reminder_1', 'queued', 'auto-reminder', '{$ago(1)} 09:00:00'), (2, 6, 'proforma_reminder_1', 'failed', 'auto-reminder', '{$ago(1)} 09:00:00')");
    $pdo->exec("INSERT INTO erp_company_data (id, proforma_company_name) VALUES (1, 'SL FOOD')");
    $pdo->exec("INSERT INTO n_prod_param (code, value) VALUES ('liquidity.client_terms_days', '10')");
};
$snapshot = function () use ($pdo): array {
    $out = [];
    foreach (['document_proforma', 'document_proforma_product', 'customer_order', 'n_proforma_payment', 'communication_message', 'n_proforma_sms', 'customer'] as $t) {
        $out[$t] = $pdo->query("SELECT * FROM {$t} ORDER BY id")->fetchAll();
    }
    return $out;
};
$journal = fn() => $pdo->query("SELECT id_user, action, entity, entity_id, before_json, after_json FROM n_prod_audit_log ORDER BY id")->fetchAll();
$container = function () use ($pdo) {
    $b = new DI\ContainerBuilder();
    $b->useAutowiring(true);
    $b->addDefinitions([
        PDO::class => $pdo,
        WorkshopConfig::class => new WorkshopConfig(['PRODUCTION_JWT_SECRET' => str_repeat('s', 48), 'API_BASE_URL' => 'https://erp.test']),
        App\Services\Communication\SmtpTransport::class => new class implements App\Services\Communication\SmtpTransport {
            public function send(array $account, string $to, string $subject, string $body, string $messageId, array $attachments = [], ?string $footer = null): string { throw new RuntimeException('Aucun e-mail dans ce test.'); }
        },
        App\Services\Logistics\Sms\SmsTransport::class => new class implements App\Services\Logistics\Sms\SmsTransport {
            public function name(): string { return 'test'; }
            public function delivers(): bool { return false; }
            public function send(string $to, string $text, array $context = []): array { throw new RuntimeException('Aucun SMS dans ce test.'); }
        },
    ]);
    return $b->build();
};

$ids = [1, 2, 3, 4, 5, 6, 7, 999];

// --- 1. Ancien chemin des Przypomnienia (PaymentReminderController::markPaid avant [462]) ---------------------------
$fixture();
$c = $container();
$old = ['done' => 0, 'failed' => []];
foreach ($ids as $id) {
    // Code d'origine : if ($this->proformas->markPaid($id)) $done++; else $failed[] = $id; (exception → failed)
    try {
        if ($c->get(ProformaService::class)->markPaid($id)) $old['done']++; else $old['failed'][] = $id;
    } catch (Throwable $e) {
        $old['failed'][] = $id;
    }
}
$oldDb = $snapshot();

// --- 1 bis. Nouveau chemin -----------------------------------------------------------------------------------------
$fixture();
$c = $container();
$paid = $c->get(ProformaPaidService::class);
$new = $paid->markPaid(array_merge($ids, ['2', [1], 'x', -3]), 7, 'payment_reminders');
$newDb = $snapshot();
$check($oldDb === $newDb, 'base identique à l\'ancien chemin des Przypomnienia (proformas, pozycje, commandes, wpłaty, messages, SMS)');
$check($old['done'] === count($new['paid']) + count($new['already']) && $old['failed'] === array_keys($new['failed']), 'mêmes réussites et mêmes refus que l\'ancien chemin');
$check($new['paid'] === [1, 5, 6, 7] && $new['already'] === [2] && $new['failed'] === [3 => 'anulowana', 4 => 'bez pozycji', 999 => 'nie istnieje'],
    'issued, archived, NULL, « Issued » → opłacona ; déjà payée → inchangée ; anulowana, sans pozycje, inexistante → refus motivés ; [1], « x », -3 ignorés');
$st = array_column($newDb['document_proforma'], 'status', 'id');
$check($st[1] === 'paid' && $st[2] === 'paid' && $st[3] === 'cancelled' && $st[4] === 'issued' && $st[5] === 'paid' && $st[6] === 'paid' && $st[8] === 'issued', 'statuts attendus');
$check(count($newDb['n_proforma_payment']) === 1 && $newDb['n_proforma_payment'][0]['id_proforma'] == 2, 'Płatności dnia : aucune wpłata écrite (comme avant), celle de PF-2 intacte');
$check(array_column($newDb['communication_message'], 'status') === ['sent', 'sent', 'cancelled', 'failed'] && $newDb['communication_message'][2]['error_message'] === 'Anulowane : proforma opłacona przed wysyłką.',
    'décision du 04.12.2026 : le rappel en file de PF-7 est annulé (« cancelled », gardé) ; envoyés et en erreur inchangés');
$j = $journal();
$check(count($j) === 4 && array_column($j, 'entity_id') === ['1', '5', '6', '7'] && array_unique(array_column($j, 'action')) === ['paid'] && array_unique(array_column($j, 'id_user')) === [7]
    && json_decode($j[1]['before_json'], true) === ['status' => 'archived'] && json_decode($j[2]['before_json'], true) === ['status' => null]
    && json_decode($j[0]['after_json'], true) === ['status' => 'paid', 'source' => 'payment_reminders'], 'journal : une ligne par proforma réellement marquée (kto, avant, skąd)');

// --- 2. Idempotence --------------------------------------------------------------------------------------------------
$again = $paid->markPaid([1, 2, 5, 6, 7], 8, 'payment_reminders');
$check($again['paid'] === [] && $again['already'] === [1, 2, 5, 6, 7] && $snapshot() === $newDb && count($journal()) === 4, 'relance : rien ne change (ni base ni journal)');
foreach ([[], [0, 'a'], range(1, 201)] as $bad) {
    try { $paid->markPaid($bad, 7, 'payment_reminders'); $check(false, 'lot invalide refusé'); } catch (CustomException $e) { $check($e->getCode() === 422, 'lot invalide refusé : ' . $e->getMessage()); }
}
try { $paid->markOne(8, 7, 'inna_strona'); $check(false, 'source inconnue refusée'); } catch (InvalidArgumentException) { $check(true, 'source inconnue refusée'); }

// --- 2 bis. Rappel mis en file après coup pour une proforma payée : le worker ne l'envoie pas ---------------------
$pdo->exec("INSERT INTO communication_message (id, id_customer, id_proforma, message_type, status, created_by, created_at) VALUES
    (50, 1, 1, 'proforma_reminder_3', 'queued', 'auto-reminder', NOW()), (51, 1, 8, 'proforma_reminder_1', 'queued', 'auto-reminder', NOW())");
$w = $c->get(App\Services\Communication\CommunicationEmailDeliveryWorker::class)->processMessageNow(50);
$m = array_column($pdo->query('SELECT id, status FROM communication_message WHERE id IN (50, 51)')->fetchAll(), 'status', 'id');
$check($w['status'] === 'cancelled' && $m[50] === 'cancelled' && $m[51] === 'queued', 'worker : rappel d\'une proforma payée arrêté juste avant l\'envoi (aucun SMTP) ; proforma non payée : rappel gardé');
$pdo->exec('DELETE FROM communication_message WHERE id IN (50, 51)');

// --- 3. Verrou : deux enregistrements simultanés -------------------------------------------------------------------
$other = new PDO($dsn . ';dbname=' . $db . ';charset=utf8mb4', $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$other->beginTransaction();
$other->query('SELECT id FROM document_proforma WHERE id = 8 FOR UPDATE')->fetchAll();
$pdo->exec('SET SESSION innodb_lock_wait_timeout = 1');
try {
    $paid->markOne(8, 7, 'payment_reminders');
    $check(false, 'proforma verrouillée ailleurs : attente');
} catch (PDOException $e) {
    $check(str_contains($e->getMessage(), 'Lock wait timeout'), 'proforma verrouillée ailleurs : le second enregistrement attend (pas de double écriture)');
}
$other->exec("UPDATE document_proforma SET status = 'paid' WHERE id = 8");
$other->commit();
$check($paid->markOne(8, 7, 'payment_reminders') === 'already' && count($journal()) === 4, 'après l\'autre enregistrement : « déjà payée », rien d\'écrit');
$pdo->exec('SET SESSION innodb_lock_wait_timeout = 50');

// --- 4. /client-orders : ancien OrderPaymentService (git HEAD avant [462]) contre le nouveau ------------------------
$app = realpath(__DIR__ . '/..');
$top = trim((string) shell_exec('git -C ' . escapeshellarg($app) . ' rev-parse --show-toplevel 2>/dev/null'));
$rel = $top !== '' ? substr($app, strlen($top) + 1) : '';
// Dernier commit avant [462] (branche claude/mq-f) : le code d'origine des deux gestes.
$base = trim((string) shell_exec('git -C ' . escapeshellarg($app) . ' rev-parse --verify --quiet 11ca077e^{commit} 2>/dev/null'));
$load = function (string $file) use ($app, $rel, $base): ?string {
    if ($base === '' || $rel === '') return null;
    $code = shell_exec('git -C ' . escapeshellarg($app) . ' show ' . escapeshellarg($base . ':' . $rel . '/' . $file) . ' 2>/dev/null');
    return is_string($code) && $code !== '' ? $code : null;
};
$oldSvc = $load('App/Services/Client/Order/OrderPaymentService.php');
$oldRepo = $load('App/Repositories/Client/Order/OrderPaymentRepository.php');
if ($oldSvc === null || $oldRepo === null || str_contains($oldSvc, 'ProformaPaidService')) {
    $check(false, 'ancien OrderPaymentService introuvable dans git (commit sans [462])');
} else {
    // Code d'origine tel quel, sous le namespace OldPay (declare retiré : eval ne l'accepte pas en tête).
    eval('?>' . str_replace(['declare(strict_types=1);', 'namespace App\Repositories\Client\Order;'], ['', 'namespace OldPay;'], $oldRepo));
    eval('?>' . str_replace(['declare(strict_types=1);', 'namespace App\Services\Client\Order;', 'use App\Repositories\Client\Order\OrderPaymentRepository;'],
        ['', 'namespace OldPay;', 'use OldPay\OrderPaymentRepository;'], $oldSvc));
    $scenario = function (object $svc, bool $isNew): array {
        $r = [];
        $call = function (callable $fn) use (&$r) { try { $r[] = $fn(); } catch (Throwable $e) { $r[] = get_class($e) . ':' . $e->getMessage() . ':' . $e->getCode(); } };
        $set = fn(int $o, bool $p) => $isNew ? $svc->setPaid($o, $p, 7) : $svc->setPaid($o, $p);
        $call(fn() => $set(101, true));   // issued → opłacona
        $call(fn() => $set(101, true));   // déjà opłacona
        $call(fn() => $set(102, false));  // cofnij (PF-2 payée, wpłata Płatności dnia gardée)
        $call(fn() => $set(102, false));  // déjà nieopłacona
        $call(fn() => $set(103, true));   // anulowana
        $call(fn() => $set(104, true));   // sans proforma
        $call(fn() => $set(105, true));   // gratis
        $call(fn() => $set(999, true));   // pas de commande
        return $r;
    };
    $fixture();
    $oldOut = $scenario($container()->get(OldPay\OrderPaymentService::class), false);
    $oldDb = $snapshot();
    $fixture();
    $newOut = $scenario($container()->get(OrderPaymentService::class), true);
    $newDb = $snapshot();
    $check($oldDb === $newDb, '/client-orders : base identique à l\'ancien interrupteur (opłacona, cofnij, refus)');
    $norm = fn(array $o) => array_map(fn($x) => is_string($x) ? preg_replace('/^[^:]*:/', '', $x) : $x, $o);
    $check($norm($oldOut) === $norm($newOut), '/client-orders : mêmes réponses et mêmes refus (messages et codes)');
    $st = array_column($newDb['document_proforma'], 'status', 'id');
    $check($st[1] === 'paid' && $st[2] === 'issued' && count($newDb['n_proforma_payment']) === 1, 'opłacona puis cofnij : statuts ; la wpłata de Płatności dnia reste (comme avant : question ouverte)');
    $j = $journal();
    $check(array_map(fn($r) => $r['action'] . ':' . $r['entity_id'], $j) === ['paid:1', 'unpaid:2'] && json_decode($j[1]['after_json'], true) === ['status' => 'issued', 'source' => 'client_orders'],
        'journal : opłacona et cofnij, une fois chacun');
}

// --- 5. État de la colonne Płatność --------------------------------------------------------------------------------
$fixture();
$c = $container();
$states = $c->get(OrderPaymentService::class)->paymentStates([1, 2, 3, 5, 6, 8, null], $today);
$check($states[1]['paid'] === false && $states[1]['level'] === 2 && $states[1]['days_over'] === 6, 'PF-1 : nieopłacona, przypomnienie 2/5, po terminie 6 dni (20 dni − termin klienta 14)');
$check($states[2]['paid'] === true && $states[3]['cancelled'] === true && $states[5]['archived'] === true, 'opłacona, anulowana, archiwalna');
$check($states[6]['level'] === 0 && $states[6]['days_over'] === 0, 'PF-6 : rappel en échec non compté, 3 dni < termin par défaut 10 (paramètre)');
$check($states[8]['days_over'] === 0 && !isset($states[0]), 'PF-8 dans le délai ; pas de ligne sans proforma');

$pdo->exec("DROP DATABASE IF EXISTS {$db}");
echo $fail ? "\n{$fail} FAIL\n" : "\nall ok\n";
exit($fail ? 1 : 0);
