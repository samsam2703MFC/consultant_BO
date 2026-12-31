<?php
/**
 * E-mail « Wysyłka zamówienia » avec le WZ et contrôle de Wyślij dzień (repris de ProductionApp : ShipmentMailService,
 * ShipmentDispatchService::preview), sur une base MariaDB locale jetable (TFB_TEST_DSN, défaut socket local) avec la
 * migration 281. Aucun envoi : le transport SMTP est remplacé (appels comptés), le PDF du WZ aussi ; sans base : SKIPPED.
 * 1. Migration 281 : quatre modèles pl / en / fr / nl rendus sans variable inconnue, rejouable, index idx_shipment_notice.
 * 2. Contrôle par client : sklep (références), e-mail (langue, adresse), Dystrybucja, brak avec raison.
 * 3. Mise en file : seulement sur demande, une fois par WDT, langue du client (repli fr), WZ joint, compte Logistyka.
 * 4. system.auto_send = 0 : szkic jamais pris par le worker, « Wyślij e-mail WZ » le met en file.
 * 5. Refus : client du réseau, WZ ambigu, PDF invalide (rien n'est écrit), WZ déjà envoyé par la Dystrybucja.
 * 6. Worker : envoi avec son PDF, PDF altéré refusé, envoi interrompu → « failed » (pas de second essai automatique).
 * 7. Branchements : routes sous /ajax/shipments, assistant, liste des expéditions, archive, droits inchangés.
 *
 *   php tests/shipment_mail_test.php
 */
declare(strict_types=1);
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Core\Web\PageAccess;
use App\Repositories\Client\Order\ShipmentNoticeRepository;
use App\Repositories\Communication\CommunicationMessageAttachmentRepository;
use App\Repositories\Communication\CommunicationMessageRepository;
use App\Repositories\Communication\CommunicationTemplateRepository;
use App\Repositories\Communication\DocumentDistributionRepository;
use App\Repositories\Communication\EmailAccountRepository;
use App\Services\Client\Order\ShipmentMailService;
use App\Services\Communication\CommunicationEmailDeliveryWorker;
use App\Services\Communication\DocumentDistributionService;
use App\Services\Communication\EmailAccountService;
use App\Services\Communication\MailDeliveryPolicy;
use App\Services\Communication\MailEventSource;
use App\Services\Communication\SmtpTransport;
use App\Services\Communication\TemplateRenderer;
use App\Services\Document\WZService;
use App\Services\Mail\MailFooterService;
use App\Services\Shipping\ShipmentDispatchControlService;
use App\Services\Workshop\Migration\MigrationRunner;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };
$root = dirname(__DIR__);

$dsn = (getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock') . ';charset=utf8mb4';
try {
    $pdo = new PDO($dsn, getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) { echo "shipment_mail_test: SKIPPED (pas de base)\n"; exit(0); }

$db = 'erp_shipment_mail_test';
$pdo->exec("DROP DATABASE IF EXISTS $db"); $pdo->exec("CREATE DATABASE $db"); $pdo->exec("USE $db");
try {
    // Schéma minimal (colonnes lues par le code), adresses fictives en .invalid.
    $pdo->exec("CREATE TABLE customer (id INT PRIMARY KEY, company VARCHAR(100), name VARCHAR(50) NULL, surname VARCHAR(50) NULL, email_head VARCHAR(190) NULL,
        email_accountant VARCHAR(190) NULL, email_salesman VARCHAR(190) NULL, phone_head VARCHAR(40) NULL, phone_alt VARCHAR(40) NULL,
        communication_lang CHAR(2) NOT NULL DEFAULT 'fr', franchisee_uid VARCHAR(64) NULL, franchise_network_id INT NULL, credentials TEXT NULL, type INT NULL, active TINYINT DEFAULT 1) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE customer_order (id INT AUTO_INCREMENT PRIMARY KEY, id_customer INT, reference VARCHAR(64) NULL, status INT NOT NULL DEFAULT 1,
        expected_shipping_date DATETIME NULL, id_wdt INT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE customer_order_status_type (id INT PRIMARY KEY, name VARCHAR(64)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE webhook_outbox_shipments (id INT AUTO_INCREMENT PRIMARY KEY, id_order INT) ENGINE=InnoDB");
    foreach (MigrationRunner::splitStatements((string) file_get_contents($root . '/migrations/tfb/280_shipment_versions_grouped.sql')) as $sql) $pdo->exec($sql);
    $pdo->exec("CREATE TABLE shipment_log (id INT AUTO_INCREMENT PRIMARY KEY, shipment_date DATE, id_customer INT, id_wz INT, id_cmr INT NULL, id_wdt INT NULL, id_diff INT NULL) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE document_wz (id INT PRIMARY KEY, id_customer INT, doc_num VARCHAR(40), established_date DATE, consignor_name VARCHAR(100) NULL) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE erp_company_data (id INT PRIMARY KEY, wz_company_name VARCHAR(100)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE communication_template (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, template_type VARCHAR(64), language_code CHAR(2), name VARCHAR(160),
        subject_template VARCHAR(255), body_template MEDIUMTEXT, version INT UNSIGNED NOT NULL DEFAULT 1, is_active TINYINT(1) NOT NULL DEFAULT 1,
        is_default TINYINT(1) NOT NULL DEFAULT 0, created_by VARCHAR(160) NULL, created_at DATETIME DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE communication_message (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, message_type VARCHAR(64) NOT NULL, template_id INT UNSIGNED NULL,
        template_version INT UNSIGNED NULL, id_customer INT UNSIGNED NULL, id_difference INT UNSIGNED NULL, id_wdt INT UNSIGNED NULL, id_proforma INT UNSIGNED NULL,
        id_invoice INT UNSIGNED NULL, id_email_account INT UNSIGNED NULL, recipient_email VARCHAR(255) NOT NULL, sender_email VARCHAR(255) NULL, reply_to_email VARCHAR(255) NULL,
        subject_text VARCHAR(255) NOT NULL, body_text MEDIUMTEXT NOT NULL, variables_json JSON NOT NULL, was_edited TINYINT(1) NOT NULL DEFAULT 0,
        status ENUM('draft','queued','processing','sent','failed','cancelled') NOT NULL DEFAULT 'draft', provider_message_id VARCHAR(255) NULL,
        message_id_header VARCHAR(255) NULL UNIQUE, error_message TEXT NULL, created_by VARCHAR(160) NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        queued_at DATETIME NULL, locked_at DATETIME NULL, locked_by VARCHAR(160) NULL, attempts INT UNSIGNED NOT NULL DEFAULT 0, next_try_at DATETIME NULL, sent_at DATETIME NULL,
        INDEX idx_communication_message_id_wdt (id_wdt)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE communication_message_attachment (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, id_message BIGINT UNSIGNED NOT NULL, filename VARCHAR(255),
        mime_type VARCHAR(100), content_sha256 CHAR(64), content LONGBLOB) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE communication_message_attempt (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, id_message BIGINT UNSIGNED, attempt_no INT, status VARCHAR(20),
        provider_message_id VARCHAR(255) NULL, error_message TEXT NULL, started_at DATETIME, finished_at DATETIME) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE communication_email_account (id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100), purpose VARCHAR(20), from_email VARCHAR(190), reply_to_email VARCHAR(190),
        smtp_secret VARCHAR(190) NULL, is_active TINYINT(1) DEFAULT 1) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE n_prod_param (code VARCHAR(64) PRIMARY KEY, value VARCHAR(255)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE n_doc_distribution (id_customer INT, doc_key VARCHAR(20), mail_to VARCHAR(10) NOT NULL DEFAULT '', mail_address VARCHAR(190) NULL,
        paper_copies TINYINT UNSIGNED NOT NULL DEFAULT 0, sms TINYINT(1) NOT NULL DEFAULT 0, updated_by VARCHAR(100) NULL, PRIMARY KEY (id_customer, doc_key)) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE n_doc_distribution_moment (doc_key VARCHAR(20) PRIMARY KEY, moment VARCHAR(30), updated_by VARCHAR(100) NULL) ENGINE=InnoDB");
    $pdo->exec("CREATE TABLE n_mail_rule (id INT AUTO_INCREMENT PRIMARY KEY, code VARCHAR(32), event VARCHAR(32), template_type VARCHAR(64), recipient_kind VARCHAR(20),
        enabled TINYINT(1) NOT NULL DEFAULT 0, start_ref_id BIGINT NULL, enabled_at DATETIME NULL, sort_order INT DEFAULT 0) ENGINE=InnoDB");

    // 1. Migration 281 (deux passages : rejouable).
    $migration = (string) file_get_contents($root . '/migrations/tfb/281_shipment_notice_email.sql');
    foreach ([1, 2] as $pass) foreach (MigrationRunner::splitStatements($migration) as $sql) $pdo->exec($sql);
    $col = fn(string $sql) => $pdo->query($sql)->fetchColumn();
    $templates = $pdo->query("SELECT language_code, subject_template, body_template FROM communication_template WHERE template_type = 'shipment_notice' ORDER BY id")->fetchAll();
    $check(array_column($templates, 'language_code') === ['pl', 'en', 'fr', 'nl'], 'migration 281 : quatre modèles pl, en, fr, nl, une seule fois après deux passages');
    $check((int) $col("SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'communication_message' AND INDEX_NAME = 'idx_shipment_notice'") === 2,
        'index idx_shipment_notice (id_wdt, message_type)');
    $check(!preg_match('/ALTER TABLE customer|communication_language/i', implode("\n", MigrationRunner::splitStatements($migration))), 'pas de colonne de langue ajoutée : customer.communication_lang existe déjà (060)');
    $vars = ['document' => ['number' => 'WZ/7/2026', 'date' => '21.12.2026', 'label' => 'WZ'], 'shipment' => ['date' => '21.12.2026'],
        'client' => ['company' => 'Client Exemple', 'contact_name' => 'Jean Exemple'], 'company' => ['name' => 'Atelier Exemple'], 'today' => ['date' => '21.12.2026']];
    $renderer = new TemplateRenderer();
    $subjects = [];
    foreach ($templates as $t) {
        try {
            $subjects[$t['language_code']] = $renderer->render($t['subject_template'], $vars);
            $body = $renderer->render($t['body_template'], $vars);
            $check(str_contains($body, 'WZ/7/2026') && str_contains($body, '21.12.2026') && str_contains($body, 'Atelier Exemple') && str_contains($body, 'Jean Exemple')
                && str_contains($body, "\n\n") && !str_contains($body, '\\n'), 'modèle ' . $t['language_code'] . ' : numéro, date, contact, signature, paragraphes');
        } catch (\Throwable $e) { $check(false, 'modèle ' . $t['language_code'] . ' : ' . $e->getMessage()); }
    }
    echo 'objets : ' . json_encode($subjects, JSON_UNESCAPED_UNICODE) . "\n";
    $check($subjects === ['pl' => 'Państwa zamówienie zostało wysłane – WZ/7/2026', 'en' => 'Your order has been shipped – WZ/7/2026',
        'fr' => 'Votre commande a été expédiée – WZ/7/2026', 'nl' => 'Uw bestelling is verzonden – WZ/7/2026'], 'objets des quatre langues');
    $check(ShipmentMailService::language('NL') === 'nl' && ShipmentMailService::language('') === 'fr' && ShipmentMailService::language('de') === 'fr'
        && ShipmentMailService::language(null) === 'fr', 'langue : celle du client parmi pl/en/fr/nl, sinon fr');

    // Données : clients fictifs, comptes, Dystrybucja (WZ sur papier par défaut, règle SHIPMENT_SENT active).
    $creds = json_encode(['secret' => str_repeat('ab', 32), 'webhooks_base_url' => 'https://shop.example.invalid/']);
    $ins = $pdo->prepare('INSERT INTO customer (id, company, name, surname, email_head, email_accountant, email_salesman, communication_lang, franchisee_uid, franchise_network_id, credentials) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
    foreach ([
        [1, 'Boulangerie Exemple', 'Anna', 'Testowa', 'head1@example.invalid', null, null, 'nl', null, null, null],
        [2, 'Sklep Sieci A', null, null, 'shop2@example.invalid', null, null, 'fr', 'shop-2', 3, $creds],
        [3, 'Sklep Sieci B', null, null, null, null, null, 'fr', 'shop-3', 3, json_encode(['secret' => 'zly', 'webhooks_base_url' => 'x'])],
        [4, 'Franczyza bez sklepu', null, null, 'f4@example.invalid', null, null, 'fr', null, 3, null],
        [5, 'Hurt bez adresu', null, null, '', null, 'nie-adres', 'fr', null, null, null],
        [6, 'Hurt Dystrybucja', null, null, 'h6@example.invalid', 'acc6@example.invalid', null, 'fr', null, null, null],
        [7, 'Sklep bez referencji', null, null, null, null, null, 'fr', 'shop-7', 3, $creds],
        [8, 'Restauracja Testowa', 'Jan', 'Próbny', 'r8@example.invalid', null, null, 'pl', null, null, null],
        [9, 'Shop Example Ltd', null, null, null, null, 'sales9@example.invalid', 'en', null, null, null],
    ] as $c) $ins->execute($c);
    $pdo->exec("INSERT INTO communication_email_account (id, name, purpose, from_email, reply_to_email, is_active) VALUES
        (1, 'Finanse', 'finance', 'finance@example.invalid', 'finance@example.invalid', 1), (2, 'Logistyka', 'logistics', 'logistyka@example.invalid', 'logistyka@example.invalid', 1)");
    $pdo->exec("INSERT INTO n_doc_distribution_moment (doc_key, moment) VALUES ('wz', 'shipment_sent'), ('ppwr', 'shipment_sent')");
    $pdo->exec("INSERT INTO n_doc_distribution (id_customer, doc_key, mail_to, paper_copies) VALUES (0, 'wz', '', 2), (0, 'ppwr', 'head', 0), (6, 'wz', 'acc', 0), (6, 'ppwr', 'head', 0)");
    $pdo->exec("INSERT INTO n_mail_rule (code, event, template_type, recipient_kind, enabled) VALUES ('SHIPMENT_SENT', 'shipment_sent', 'shipment_sent', 'distribution', 1)");
    $pdo->exec("INSERT INTO n_prod_param (code, value) VALUES ('system.auto_send', '1'), ('mail.footer_system', '0')");
    $pdo->exec("INSERT INTO erp_company_data (id, wz_company_name) VALUES (1, 'Atelier Exemple')");
    $pdo->exec("INSERT INTO customer_order (id, id_customer, reference, status, expected_shipping_date) VALUES
        (1, 2, 'REF-1', 1, '2026-12-21'), (2, 2, 'REF-2', 1, '2026-12-21'), (3, 2, NULL, 1, '2026-12-21'), (4, 2, 'REF-OLD', 1, '2026-12-20'),
        (5, 7, '', 1, '2026-12-21'), (6, 1, NULL, 1, '2026-12-21')");

    $wz = new class extends WZService {
        public int $calls = 0;
        public string $file = '%PDF-1.4 WZ fictif';
        public function __construct() {}
        public function generateDocumentPDF(int $id): array { $this->calls++; return ['filename' => 'WZ_WZ/' . $id . '/2026.pdf', 'file_string' => $this->file]; }
    };
    $transport = new class implements SmtpTransport {
        public array $sent = [];
        public function send(array $account, string $to, string $subject, string $body, string $messageId, array $attachments = [], ?string $footer = null): string
        { $this->sent[] = compact('to', 'subject', 'attachments'); return 'smtp-' . count($this->sent); }
    };
    $events = (new ReflectionClass(MailEventSource::class))->newInstanceWithoutConstructor();
    $distRepo = new DocumentDistributionRepository($pdo);
    $policy = new MailDeliveryPolicy('live');
    $mail = new ShipmentMailService(new ShipmentNoticeRepository($pdo), new CommunicationTemplateRepository($pdo), new EmailAccountService(new EmailAccountRepository($pdo), $transport),
        $policy, $renderer, $wz, new DocumentDistributionService($distRepo, $events), $distRepo);
    $control = new ShipmentDispatchControlService(new ShipmentNoticeRepository($pdo), $mail);

    // 2. Contrôle de Wyślij dzień.
    $k = $control->forDay('2026-12-21', [1, 2, 3, 4, 5, 6, 7, 9, 999]);
    echo 'contrôle : ' . json_encode(array_map(fn($r) => $r['channel'], $k)) . "\n";
    $check($k[1]['channel'] === 'email' && $k[1]['language'] === 'nl' && $k[1]['recipient'] === 'head1@example.invalid' && $k[1]['draft'] === false && $k[1]['reason'] === null,
        'client hors réseau : e-mail WZ, langue du client, adresse principale');
    $check($k[2]['channel'] === 'shop' && $k[2]['references'] === ['REF-1', 'REF-2'] && $k[2]['without_reference'] === 1 && str_contains((string) $k[2]['reason'], 'bez numeru'),
        'boutique intégrée : sklep (dane z WDT), références du jour, commande sans référence signalée');
    $check($k[3]['channel'] === 'none' && str_contains($k[3]['reason'], 'danych dostępowych'), 'boutique sans clé valable : brak, raison claire');
    $check($k[4]['channel'] === 'none' && str_contains($k[4]['reason'], 'skonfiguruj integrację'), 'franchisé sans intégration (franchise_network_id) : brak, ni boutique ni e-mail');
    $check($k[5]['channel'] === 'none' && str_contains($k[5]['reason'], 'Brak adresu e-mail'), 'sans adresse valable : brak');
    $check($k[6]['channel'] === 'distribution' && $k[6]['recipient'] === 'acc6@example.invalid', 'WZ déjà e-mailé par la Dystrybucja (règle active) : pas de second e-mail');
    $check($k[7]['channel'] === 'none' && str_contains($k[7]['reason'], 'bez numeru z franczyzy'), 'boutique sans référence franchise : brak');
    $check($k[9]['channel'] === 'email' && $k[9]['recipient'] === 'sales9@example.invalid' && $k[9]['language'] === 'en', 'sans adresse principale : adresse du commercial (convention de l\'ERP)');
    $check($k[999]['channel'] === 'none' && !isset($k[999]['credentials']) && !str_contains(json_encode($k), 'abab'), 'client inconnu : brak ; jamais de clé dans la réponse');

    // 3. Mise en file après Wyślij dzień.
    $pdo->exec("INSERT INTO document_wz (id, id_customer, doc_num, established_date, consignor_name) VALUES (11, 1, 'WZ/11/2026', '2026-12-21', 'Atelier Exemple'),
        (12, 2, 'WZ/12/2026', '2026-12-21', 'Atelier Exemple'), (13, 6, 'WZ/13/2026', '2026-12-21', ''), (14, 8, 'WZ/14/2026', '2026-12-21', ''),
        (15, 9, 'WZ/15/2026', '2026-12-21', ''), (16, 1, 'WZ/16/2026', '2026-12-22', ''), (17, 1, 'WZ/17/2026', '2026-12-22', ''), (18, 1, 'WZ/18/2026', '2026-12-23', '')");
    $pdo->exec("INSERT INTO shipment_log (id, shipment_date, id_customer, id_wz, id_wdt) VALUES (101, '2026-12-21', 1, 11, 201), (102, '2026-12-21', 2, 12, 202),
        (103, '2026-12-21', 6, 13, 203), (104, '2026-12-21', 8, 14, 204), (105, '2026-12-21', 9, 15, 205), (106, '2026-12-22', 1, 16, 206), (107, '2026-12-22', 1, 17, 206),
        (108, '2026-12-23', 1, 18, 208)");
    $messages = fn() => (int) $col("SELECT COUNT(*) FROM communication_message WHERE message_type = 'shipment_notice'");

    $r = $mail->forShipment(101, false, 'Wyślij dzień : Test');
    $check($r['status'] === 'skipped' && $messages() === 0 && $wz->calls === 0, 'sans demande de l\'assistant : rien n\'est préparé');
    $r = $mail->forShipment(101, true, 'Wyślij dzień : Test');
    $m = $pdo->query("SELECT * FROM communication_message WHERE message_type = 'shipment_notice'")->fetch();
    $a = $pdo->query('SELECT * FROM communication_message_attachment')->fetchAll();
    $check($r['status'] === 'queued' && $r['language'] === 'nl' && $m['status'] === 'queued' && $m['next_try_at'] !== null && (int) $m['id_wdt'] === 201 && (int) $m['id_customer'] === 1,
        'mis en file (queued) pour le worker, WDT et client du message');
    $check($m['subject_text'] === 'Uw bestelling is verzonden – WZ/11/2026' && str_contains($m['body_text'], 'Beste Anna Testowa') && str_contains($m['body_text'], '21.12.2026'),
        'objet et texte en néerlandais (langue du client), numéro du WZ, contact');
    $check($m['recipient_email'] === 'head1@example.invalid' && (int) $m['id_email_account'] === 2 && $m['sender_email'] === 'logistyka@example.invalid'
        && $m['created_by'] === 'Wyślij dzień : Test' && str_ends_with($m['message_id_header'], '@example.invalid>'), 'destinataire, compte Logistyka, auteur, Message-ID du domaine expéditeur');
    $check(count($a) === 1 && $a[0]['filename'] === 'WZ-11-2026.pdf' && $a[0]['mime_type'] === 'application/pdf' && $a[0]['content_sha256'] === hash('sha256', $wz->file),
        'une pièce jointe : le WZ en PDF avec son empreinte');
    $r = $mail->forShipment(101, true, 'Wyślij dzień : Test');
    $r2 = $mail->forShipment(101, true, null, true);
    $check($r['status'] === 'existing' && $r2['status'] === 'existing' && $messages() === 1 && $wz->calls === 1, 'idempotent par WDT : ni second message ni second PDF (assistant ou bouton)');

    $pdo->exec("UPDATE communication_template SET is_active = 0 WHERE template_type = 'shipment_notice' AND language_code = 'en'");
    $r = $mail->forShipment(105, true, null);
    $check($r['status'] === 'queued' && $r['language'] === 'fr' && str_starts_with((string) $col('SELECT subject_text FROM communication_message WHERE id_wdt = 205'), 'Votre commande a été expédiée'),
        'modèle absent dans la langue du client : repli sur le modèle français');
    $check((string) $col('SELECT created_by FROM communication_message WHERE id_wdt = 205') === 'Wyślij dzień', 'auteur par défaut « Wyślij dzień »');

    // 4. Envoi automatique coupé : szkic, puis « Wyślij e-mail WZ ».
    $pdo->exec("UPDATE n_prod_param SET value = '0' WHERE code = 'system.auto_send'");
    $check($control->forDay('2026-12-21', [8])[8]['draft'] === true, 'contrôle : szkic annoncé quand l\'envoi automatique est coupé');
    $r = $mail->forShipment(104, true, null);
    $draft = $pdo->query('SELECT id, status, queued_at, next_try_at, subject_text FROM communication_message WHERE id_wdt = 204')->fetch();
    $check($r['status'] === 'draft' && $draft['status'] === 'draft' && $draft['queued_at'] === null && $draft['next_try_at'] === null
        && $draft['subject_text'] === 'Państwa zamówienie zostało wysłane – WZ/14/2026', 'auto_send = 0 : message préparé en szkic (polonais), hors file');
    $worker = (function () use ($pdo, $transport, $policy) {
        $footers = (new ReflectionClass(MailFooterService::class))->newInstanceWithoutConstructor();
        $prop = new ReflectionProperty(MailFooterService::class, 'params');
        $prop->setValue($footers, new App\Repositories\Workshop\ParamRepository($pdo));
        return new CommunicationEmailDeliveryWorker(new CommunicationMessageRepository($pdo), new CommunicationMessageAttachmentRepository($pdo), new EmailAccountRepository($pdo),
            $transport, $policy, new App\Repositories\Document\Proforma\ProformaRepository($pdo), $footers);
    })();
    $pdo->exec("UPDATE communication_message SET status = 'sent' WHERE id_wdt IN (201, 205)"); // déjà traités : seul le szkic compte ici
    $worker->processDue(10);
    $check($transport->sent === [] && $col('SELECT status FROM communication_message WHERE id_wdt = 204') === 'draft', 'worker : le szkic ne part jamais seul');
    $r = $mail->forShipment(104, true, 'Jan', true);
    $check($r['status'] === 'queued' && (int) $r['id_message'] === (int) $draft['id'] && $messages() === 3 && $col('SELECT status FROM communication_message WHERE id_wdt = 204') === 'queued',
        '« Wyślij e-mail WZ » : le même szkic passe en file (pas de nouveau message)');
    $r = $mail->forShipment(108, true, 'Jan', true);
    $check($r['status'] === 'queued' && $col('SELECT status FROM communication_message WHERE id_wdt = 208') === 'queued', 'clic sans message existant : préparé et mis en file, même envoi automatique coupé');

    // 5. Refus.
    $before = $messages();
    $r = $mail->forShipment(102, true, null);
    $check($r['status'] === 'skipped' && str_contains($r['reason'], 'sieci') && $messages() === $before, 'client du réseau : jamais d\'e-mail WZ');
    $r = $mail->forShipment(103, true, null);
    $check($r['status'] === 'distribution' && $messages() === $before, 'WZ envoyé par la Dystrybucja : statut « distribution », aucun message');
    $r = $mail->forShipment(106, true, null);
    $check($r['status'] === 'skipped' && str_contains($r['reason'], 'jednoznacznego') && $messages() === $before, 'deux expéditions pour un WDT : WZ ambigu, refus');
    $pdo->exec("INSERT INTO document_wz (id, id_customer, doc_num, established_date) VALUES (19, 1, 'WZ/19/2026', '2026-12-24')");
    $pdo->exec("INSERT INTO shipment_log (id, shipment_date, id_customer, id_wz, id_wdt) VALUES (109, '2026-12-24', 1, 19, 209)");
    $wz->file = '<html>erreur</html>';
    $r = $mail->forShipment(109, true, null);
    $check($r['status'] === 'error' && str_contains($r['reason'], 'WZ') && $messages() === $before && (int) $col('SELECT COUNT(*) FROM communication_message_attachment') === $before
        && !$pdo->inTransaction(), 'PDF invalide : erreur, rien n\'est écrit (transaction annulée)');
    $check(!str_contains(json_encode($r), '@'), 'raisons sans adresse e-mail');
    $r = $mail->forShipment(999, true, null);
    $check($r['status'] === 'skipped' && $messages() === $before, 'expédition inconnue : rien');

    // 6. Worker.
    $wz->file = '%PDF-1.4 WZ fictif';
    $transport->sent = [];
    $res = $worker->processDue(10);
    $check(count($transport->sent) === 2 && count($transport->sent[0]['attachments']) === 1 && $transport->sent[0]['attachments'][0]['content'] === $wz->file
        && $col('SELECT status FROM communication_message WHERE id_wdt = 204') === 'sent', 'worker : e-mails en file envoyés (transport factice) avec leur WZ');
    $r = $mail->forShipment(109, true, 'Jan', true);
    $check($r['status'] === 'queued', 'PDF de nouveau valable : e-mail mis en file au clic');
    $pdo->exec("UPDATE communication_message_attachment SET content = '%PDF-1.4 modifié' WHERE id_message = " . (int) $r['id_message']);
    $transport->sent = [];
    $worker->processDue(10);
    $check($transport->sent === [] && str_contains((string) $col('SELECT error_message FROM communication_message WHERE id = ' . (int) $r['id_message']), 'WZ'),
        'PDF altéré (empreinte différente) : jamais envoyé');
    $pdo->exec("UPDATE communication_message SET status = 'processing', locked_at = DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE id = " . (int) $r['id_message']);
    $pdo->exec("INSERT INTO communication_message (message_type, recipient_email, subject_text, body_text, variables_json, status, locked_at, message_id_header)
        VALUES ('wdt', 'x@example.invalid', 'S', 'B', '{}', 'processing', DATE_SUB(NOW(), INTERVAL 1 HOUR), '<other@example.invalid>')");
    (new CommunicationMessageRepository($pdo))->resetStaleLocks();
    $check($col('SELECT status FROM communication_message WHERE id = ' . (int) $r['id_message']) === 'failed'
        && $col('SELECT error_message FROM communication_message WHERE id = ' . (int) $r['id_message']) === CommunicationMessageRepository::STALE_SHIPMENT_NOTICE
        && $col("SELECT status FROM communication_message WHERE message_type = 'wdt'") === 'queued', 'envoi interrompu : e-mail WZ en « failed » (pas de doublon), autres messages remis en file');

    // 6b. Accepté par le serveur de courrier = jamais renvoyé seul (repris de ProductionApp, étendu à tous les types).
    $pdo->exec("UPDATE communication_message SET status = 'cancelled' WHERE status IN ('queued', 'processing')");
    $pdo->exec("CREATE TABLE document_proforma (id INT PRIMARY KEY, status VARCHAR(20), is_sent_to_client TINYINT DEFAULT 0, sent_to_client_at DATETIME NULL, send_method VARCHAR(20) NULL) ENGINE=InnoDB");
    $pdo->exec("INSERT INTO document_proforma (id, status) VALUES (31, 'issued')");
    $queue = function (string $type, ?int $proforma = null) use ($pdo): int {
        $pdo->prepare("INSERT INTO communication_message (message_type, id_proforma, id_email_account, recipient_email, subject_text, body_text, variables_json, status, next_try_at, message_id_header)
            VALUES (?, ?, (SELECT MIN(id) FROM communication_email_account WHERE is_active = 1), 'x@example.invalid', 'S', 'B', '{}', 'queued', NOW(), CONCAT('<', UUID(), '@example.invalid>'))")->execute([$type, $proforma]);
        return (int) $pdo->lastInsertId();
    };
    $row = fn(int $id) => $pdo->query("SELECT status, attempts, error_message, provider_message_id, locked_by FROM communication_message WHERE id = {$id}")->fetch();
    $attempts = fn(int $id) => (int) $col("SELECT COUNT(*) FROM communication_message_attempt WHERE id_message = {$id}");
    $repo = new CommunicationMessageRepository($pdo);
    // Transport factice : $during simule ce qui se passe pendant l'envoi.
    $during = null;
    $calls = 0;
    $live = new class($during, $calls) implements SmtpTransport {
        public function __construct(private &$during, private &$calls) {}
        public function send(array $account, string $to, string $subject, string $body, string $messageId, array $attachments = [], ?string $footer = null): string
        { $this->calls++; if ($this->during) ($this->during)(); return 'provider-' . $this->calls; }
    };
    $makeWorker = function (CommunicationMessageRepository $messagesRepo) use ($pdo, $live, $policy) {
        $footers = (new ReflectionClass(MailFooterService::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(MailFooterService::class, 'params'))->setValue($footers, new App\Repositories\Workshop\ParamRepository($pdo));
        return new CommunicationEmailDeliveryWorker($messagesRepo, new CommunicationMessageAttachmentRepository($pdo), new EmailAccountRepository($pdo),
            $live, $policy, new App\Repositories\Document\Proforma\ProformaRepository($pdo), $footers);
    };
    $once = $makeWorker($repo);

    $id = $queue('proforma', 31);
    $r = $once->processMessageNow($id);
    $check($r['status'] === 'sent' && $row($id)['status'] === 'sent' && $attempts($id) === 1 && (int) $col('SELECT is_sent_to_client FROM document_proforma WHERE id = 31') === 1,
        'envoi normal : message « sent », proforma notée envoyée, une tentative dans l\'historique');

    // La suite de l'envoi échoue (table d'historique absente) : le message reste envoyé.
    $pdo->exec('RENAME TABLE communication_message_attempt TO attempt_off');
    $id = $queue('invoice');
    $r = $once->processMessageNow($id);
    $pdo->exec('RENAME TABLE attempt_off TO communication_message_attempt');
    $check($r['status'] === 'sent' && $row($id)['status'] === 'sent', 'historique non écrit après acceptation : le message reste « sent », pas de nouvel essai');

    // Accepté, mais « sent » non enregistré.
    $broken = new class($pdo) extends CommunicationMessageRepository {
        public function markSent(int $id, string $providerMessageId, int $attempt): void { throw new RuntimeException('base'); }
    };
    $id = $queue('invoice');
    $before = $calls;
    $r = $makeWorker($broken)->processMessageNow($id);
    $m = $row($id);
    $check($r['status'] === 'failed' && str_contains($r['message'], 'przyjął') && $m['status'] === 'failed' && $m['error_message'] === CommunicationMessageRepository::ACCEPTED_UNCONFIRMED
        && $m['provider_message_id'] === 'provider-' . $calls, 'accepté mais non confirmé en base : « failed » avec la raison, identifiant du serveur gardé');
    $once->processDue(10);
    $check($calls === $before + 1, '... et la file ne le renvoie pas');

    // Base coupée pour les deux écritures : la marque posée avant l'envoi suffit.
    $dead = new class($pdo) extends CommunicationMessageRepository {
        public function markSent(int $id, string $providerMessageId, int $attempt): void { throw new RuntimeException('base'); }
        public function markUnconfirmed(int $id, string $providerMessageId, int $attempt): void { throw new RuntimeException('base'); }
    };
    $id = $queue('proforma', 31);
    $r = $makeWorker($dead)->processMessageNow($id);
    $check($r['status'] === 'failed' && $row($id)['status'] === 'processing' && $row($id)['locked_by'] === CommunicationMessageRepository::TRANSPORT_STARTED, 'base coupée après l\'acceptation : message laissé « processing », marqué');
    $pdo->exec("UPDATE communication_message SET locked_at = DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE id = {$id}");
    $before = $calls;
    $once->processDue(10);
    $check($calls === $before && $row($id)['status'] === 'failed' && $row($id)['error_message'] === CommunicationMessageRepository::STALE_TRANSPORT, 'verrou expiré après remise au serveur : « failed », jamais remis en file (tout type)');

    // Refus du serveur : report puis échec, comme avant.
    $during = function () { throw new RuntimeException('refus'); };
    $id = $queue('invoice');
    $r = $once->processMessageNow($id);
    $check($r['status'] === 'queued' && $row($id)['status'] === 'queued' && $row($id)['error_message'] === 'refus' && $row($id)['locked_by'] === null && $attempts($id) === 1, 'refus du serveur : nouvel essai prévu');
    $pdo->exec("UPDATE communication_message SET attempts = 50, next_try_at = NOW() WHERE id = {$id}");
    $r = $once->processMessageNow($id);
    $check($r['status'] === 'failed' && $row($id)['status'] === 'failed', 'dernière tentative refusée : « failed »');
    $during = null;

    // Worker en retard : son message a été repris par un autre.
    $id = $queue('invoice');
    $late = $repo->claimById($id, 'worker-a');
    $pdo->exec("UPDATE communication_message SET locked_at = DATE_SUB(NOW(), INTERVAL 1 HOUR) WHERE id = {$id}");
    $repo->resetStaleLocks();
    $pdo->exec("UPDATE communication_message SET next_try_at = NOW() WHERE id = {$id}");
    $new = $repo->claimById($id, 'worker-b');
    $check((int) $new['attempts'] === 2 && !$repo->beginTransport($id, (int) $late['attempts']) && !$repo->scheduleRetry($late, 'x', 60, false), 'worker en retard : n\'envoie pas et ne reporte pas le message repris');
    $refused = false;
    try { $repo->markSent($id, 'p', (int) $late['attempts']); } catch (RuntimeException) { $refused = true; }
    $check($refused && $row($id)['status'] === 'processing' && $row($id)['locked_by'] === 'worker-b', '... ni ne confirme à la place de l\'autre');
    $check($repo->beginTransport($id, 2), 'le worker qui tient le message peut envoyer');
    $repo->markSent($id, 'p2', 2);
    $check($row($id)['status'] === 'sent', '... et confirmer');
} finally {
    $pdo->exec("DROP DATABASE IF EXISTS $db");
}

// 7. Branchements.
$routes = (string) file_get_contents($root . '/App/Core/Routes/Shipping/ShippingRoutes.php');
$check(str_contains($routes, "'/ajax/shipments/dispatch-control'") && str_contains($routes, "'/ajax/shipments/{id:\\d+}/shipment-mail'"), 'routes sous /ajax/shipments (protection des voisines)');
$check(PageAccess::keyFor('/shipments') === 'shipping' && PageAccess::keyFor('/shipping/wizard') === 'shipping', 'droits inchangés (« shipping »)');
$svc = (string) file_get_contents($root . '/App/Services/Shipping/ShippingService.php');
$check(str_contains($svc, "(\$data['shipment_mail'] ?? false) === true") && str_contains($svc, '!$network'), 'Wyślij dzień : e-mail seulement sur demande explicite, jamais pour le réseau');
$ctl = (string) file_get_contents($root . '/App/Controllers/Web/Shipping/ShipmentMailController.php');
$check(str_contains($ctl, "str_starts_with((string) \$request->headers->get('Content-Type', ''), 'application/json')"), 'bouton : corps JSON exigé (comme Przelicz różnice)');
$wizard = (string) file_get_contents($root . '/App/Views/shipping/wizard.twig');
$check(str_contains($wizard, "/ajax/shipments/dispatch-control") && str_contains($wizard, 'shipment_mail: wantsMail(c)') && str_contains($wizard, 'Powiadomienie po wysyłce')
    && !str_contains($wizard, 'rounded-pill') && !str_contains($wizard, 'rounded-circle'), 'assistant : colonne « Powiadomienie », choix de l\'e-mail, sans pastilles rondes');
$check(str_contains($wizard, "c.mail === true ? ' checked'") && str_contains($wizard, "c.mail === true);") && !str_contains($wizard, 'c.mail !== false'), 'wizard : case « e-mail z WZ » décochée par défaut, envoi seulement si cochée');
$list = (string) file_get_contents($root . '/App/Views/document/shipping/overview.view.php');
$check(str_contains($list, 'sendShipmentMail(') && str_contains($list, "/shipment-mail'"), 'Wysyłki i dokumenty : « Wyślij e-mail WZ »');
$check(str_contains((string) file_get_contents($root . '/App/Repositories/Client/Order/OrderRepository.php'), 'AS shipment_mail_status')
    && str_contains((string) file_get_contents($root . '/App/Views/client/order/archive.view.php'), "shipment_mail_status"), 'archive : statut de l\'e-mail WZ');
$check(EmailAccountService::purposeOf('shipment_notice') === 'logistics' && isset(App\Services\Communication\CommunicationService::TEMPLATE_TYPES['shipment_notice']),
    'type de modèle déclaré (Komunikacja › Szablony), compte Logistyka');
// Komunikacja › Szablony : chaque variable de l'e-mail (sauf l'étiquette fixe « WZ ») est proposée, et l'aperçu de nos quatre modèles est complet.
$tpl = (string) file_get_contents($root . '/App/Views/communication/templates.view.php');
$palette = preg_match('/shipment_notice: \\[(.*?)\\n    \\]/s', $tpl, $m) && preg_match_all("/\\['([a-z_.]+)', '[^']+'\\]/", $m[1], $keys) ? $keys[1] : [];
$known = [];
foreach ((new ReflectionMethod(ShipmentMailService::class, 'variables'))->invoke((new ReflectionClass(ShipmentMailService::class))->newInstanceWithoutConstructor(),
    ['wz_number' => 'WZ/1', 'consignor_name' => 'Atelier Exemple'], []) as $group => $values) foreach (array_keys($values) as $key) $known[] = "{$group}.{$key}";
sort($known); sort($palette);
$check($palette === array_values(array_diff($known, ['document.label'])), 'éditeur de modèles : exactement les variables de l\'e-mail WZ');
$check(str_contains($tpl, "type === 'shipment_notice'") && str_contains($tpl, 'data.shipment = {date:'), 'aperçu : date d\'expédition remplie');

echo $fail === 0 ? "shipment_mail_test: OK\n" : "shipment_mail_test: {$fail} FAIL\n";
exit($fail === 0 ? 0 : 1);
