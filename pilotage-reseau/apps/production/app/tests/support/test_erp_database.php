<?php
declare(strict_types=1);

use App\Services\Workshop\Migration\MigrationRunner;

/**
 * Base jetable complète pour un test : structure des tables d'origine recopiée depuis TFB_TEST_SOURCE_DB (défaut : erp),
 * AUCUNE donnée recopiée, statuts de commande de l'ERP, puis toutes les migrations tfb. Le résultat ne dépend donc ni des
 * données de la base source ni de ce que le propriétaire y a réglé. DB_* pointe ensuite sur cette base : App/Core/bootstrap.php
 * (et App/Core/init.php) chargés APRÈS l'appel l'utilisent, jamais celle du .env. La base est supprimée à la fin du
 * processus, même après une erreur fatale.
 *
 * Connexion : TFB_TEST_DSN (défaut mysql:unix_socket=/run/mysqld/mysqld.sock), TFB_TEST_USER (root), TFB_TEST_PASS (vide).
 */

/** Connexion au serveur de test, sans base ; null si aucun serveur ne répond. */
function testErpServer(): ?PDO
{
    try {
        return new PDO((getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock') . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    } catch (PDOException) {
        return null;
    }
}

/** @param callable(PDO): void|null $before données d'origine à insérer avant les migrations (comptes, działy, catégories) */
function testErpDatabase(string $name, ?callable $before = null): PDO
{
    if (!preg_match('/^[a-z0-9_]+_test$/', $name)) throw new InvalidArgumentException('Nom de base de test attendu : …_test');
    $pdo = testErpServer() ?? throw new RuntimeException('no database server (TFB_TEST_DSN)');
    $source = getenv('TFB_TEST_SOURCE_DB') ?: 'erp';
    $pdo->exec("DROP DATABASE IF EXISTS {$name}");
    $pdo->exec("CREATE DATABASE {$name} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
    register_shutdown_function(static function () use ($name): void { testErpServer()?->exec("DROP DATABASE IF EXISTS {$name}"); });

    $tables = $pdo->prepare("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_TYPE = 'BASE TABLE' AND TABLE_NAME NOT LIKE 'n\\_%'");
    $tables->execute([$source]);
    foreach ($tables->fetchAll(PDO::FETCH_COLUMN) as $t) $pdo->exec("CREATE TABLE {$name}.`{$t}` LIKE {$source}.`{$t}`");
    $pdo->exec("USE {$name}");
    testErpOrderStatuses($pdo);
    testErpComplaintColumns($pdo);
    if ($before !== null) $before($pdo);
    (new MigrationRunner($pdo, __DIR__ . '/../../migrations/tfb'))->apply();

    foreach (testErpEnv($name) as $k => $v) { putenv("{$k}={$v}"); $_ENV[$k] = $v; $_SERVER[$k] = $v; }
    return $pdo;
}

/**
 * Colonne complaint.reported_at (date du signalement, écrite par l'import des réclamations) : table d'origine de l'ERP, aucune
 * migration ne la crée. Une base source reconstituée sans elle ne doit pas faire échouer les tests qui la lisent.
 */
function testErpComplaintColumns(PDO $pdo): void
{
    $pdo->exec('ALTER TABLE complaint ADD COLUMN IF NOT EXISTS reported_at DATETIME NULL');
}

/** Les six statuts de commande de l'ERP (la liste des commandes joint cette table : un statut absent cache la commande). */
function testErpOrderStatuses(PDO $pdo): void
{
    $st = $pdo->prepare('INSERT IGNORE INTO customer_order_status_type (id, name) VALUES (?, ?)');
    foreach (App\Domain\Client\Order\CustomerOrderStatus::labels() as $id => $name) $st->execute([$id, $name]);
}

/**
 * Variables DB_* de la base de test pour un processus fils (script Bin/…, serveur php -S) : même serveur que le test, par
 * la même socket ou le même hôte — aucun compte MySQL à créer. Lancer php avec testErpPhp() : sans variables_order=EGPCS,
 * php -S ne voit pas ces variables et le .env (donc une vraie base) reprendrait la main.
 * @return array<string, string>
 */
function testErpEnv(string $name): array
{
    $dsn = [];
    foreach (explode(';', substr(getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock', 6)) as $part) {
        [$k, $v] = explode('=', $part, 2) + [1 => ''];
        $dsn[trim($k)] = trim($v);
    }
    return [
        'DB_HOST' => isset($dsn['unix_socket']) ? 'localhost;unix_socket=' . $dsn['unix_socket'] : ($dsn['host'] ?? '127.0.0.1'), 'DB_PORT' => $dsn['port'] ?? '',
        'DB_NAME' => $name, 'DB_USER' => getenv('TFB_TEST_USER') ?: 'root', 'DB_PASS' => getenv('TFB_TEST_PASS') ?: '', 'PATH' => (string) getenv('PATH'),
    ];
}

/** Port local libre, donné par le système, pour un serveur php -S de test : un port calculé peut être celui d'un autre serveur. */
function testErpPort(): int
{
    $s = stream_socket_server('tcp://127.0.0.1:0') ?: throw new RuntimeException('no free local port');
    $name = (string) stream_socket_get_name($s, false);
    fclose($s);
    return (int) substr($name, strrpos($name, ':') + 1);
}

/** @return list<string> commande php d'un processus fils qui lit testErpEnv() */
function testErpPhp(): array
{
    return [PHP_BINARY, '-d', 'variables_order=EGPCS'];
}

/**
 * Définitions PHP-DI qui ferment toute sortie (SMTP, SMS) comme App/Core/bootstrap.php les ouvre : un envoi pendant le test
 * est une erreur, jamais un message parti.
 * @return array<class-string, object>
 */
function testErpNoSend(): array
{
    return [
        App\Services\Communication\SmtpTransport::class => new class implements App\Services\Communication\SmtpTransport {
            public function send(array $account, string $to, string $subject, string $body, string $messageId, array $attachments = [], ?string $footer = null): string { throw new RuntimeException('no e-mail in tests'); }
        },
        App\Services\Logistics\Sms\SmsTransport::class => new class implements App\Services\Logistics\Sms\SmsTransport {
            public function name(): string { return 'test'; }
            public function delivers(): bool { return false; }
            public function send(string $to, string $text, array $context = []): array { throw new RuntimeException('no SMS in tests'); }
        },
    ];
}

/**
 * Petit jeu de données fictif et complet pour testErpDatabase(…, 'testErpSampleData') : deux comptes, un fournisseur, une matière en
 * grammes dans la recette d'un produit vendu, un semi-produit, un client francophone avec son tarif, un second client sans commande, une commande expédiée la semaine dernière
 * (WZ, CMR, WDT, shipment_log) et une commande avec proforma, à livrer demain. Dates relatives à aujourd'hui.
 */
function testErpSampleData(PDO $pdo): void
{
    $day = fn(string $move): string => date('Y-m-d', strtotime($move));
    $insert = function (string $table, array $row) use ($pdo): void {
        $pdo->prepare("INSERT INTO {$table} (" . implode(', ', array_keys($row)) . ') VALUES (' . implode(', ', array_fill(0, count($row), '?')) . ')')->execute(array_values($row));
    };
    // Les colonnes sans défaut des tables d'origine que le test ne regarde pas restent vides.
    $mode = (string) $pdo->query('SELECT @@SESSION.sql_mode')->fetchColumn();
    $pdo->exec("SET SESSION sql_mode = ''");
    foreach ([1 => 'Anna', 2 => 'Piotr'] as $id => $name) $insert('user', ['id' => $id, 'name' => $name, 'surname' => 'Test', 'displayed_name' => $name . ' T.', 'email' => strtolower($name) . '@example.invalid', 'login' => strtolower($name)]);
    foreach (['g', 'ml', 'szt'] as $i => $unit) $insert('unit', ['id' => $i + 1, 'name' => $unit]);
    $insert('supplier', ['id' => 1, 'name' => 'Młyn testowy', 'phone' => '0', 'email' => 'mlyn@example.invalid', 'is_active' => 1]);
    $insert('category_material', ['id' => 1, 'name' => 'Mąki']);
    $insert('raw_material', ['id' => 1, 'name' => 'Mąka testowa', 'id_unit' => 1, 'id_category' => 1, 'id_current_supplier' => 1, 'package_size_in_base_unit' => 25000, 'price_per_unit' => 0.002]);
    $insert('production_sections', ['id' => 1, 'name' => 'Piekarnia']);
    $insert('category_product', ['id' => 1, 'name' => 'Pieczywo']);
    foreach ([1 => ['Bułka testowa', 3], 2 => ['Ciasto testowe', 1]] as $id => [$name, $type]) $insert('product_recipe', ['id' => $id, 'name' => $name, 'id_type' => $type]);
    $insert('flattened_recipe_ingredient', ['recipe_id' => 1, 'material_id' => 1, 'quantity' => 50]);
    $insert('final_product', ['id' => 1, 'name' => 'Bułka testowa', 'id_category' => 1, 'active' => 1, 'weight' => 80, 'ppc' => 60, 'ppb' => 60, 'bpc' => 1, 'cpl' => 8, 'lpp' => 8, 'cpp' => 64, 'id_section' => 1,
        'id_recipe' => 1, 'standard_price' => 20]);
    $insert('customer', ['id' => 1, 'name' => 'Jan', 'surname' => 'Test', 'company' => 'Klient testowy', 'fac_street' => 'Rue du Test', 'fac_street_num' => '1', 'fac_zip' => '1000', 'fac_town' => 'Bruxelles', 'fac_country' => 'Belgique',
        'tax_number' => 'BE0000000000', 'active' => 1, 'email_head' => 'klient@example.invalid', 'email_accountant' => 'ksiegowosc@example.invalid', 'default_currency' => 'EUR', 'communication_lang' => 'fr', 'payment_termin' => 14]);
    $insert('customer', ['id' => 2, 'name' => 'Ewa', 'surname' => 'Test', 'company' => 'Klient testowy 2', 'active' => 1, 'email_head' => 'klient2@example.invalid', 'default_currency' => 'EUR', 'communication_lang' => 'pl']);
    $insert('final_product_customer_price', ['id' => 1, 'id_customer' => 1, 'id_final_product' => 1, 'price' => 20, 'available' => 1]);

    $shipped = $day('-7 days');
    $line = ['id_palette' => 1, 'id_product' => 1, 'name' => 'Bułka testowa', 'code' => 'BT', 'quantity' => 10, 'ppc' => 60];
    $insert('customer_order', ['id' => 1, 'id_customer' => 1, 'status' => 2, 'expected_shipping_date' => $shipped, 'create_order_date' => $day('-14 days') . ' 09:00:00', 'id_wdt' => 1]);
    $insert('customer_order', ['id' => 2, 'id_customer' => 1, 'status' => 1, 'expected_shipping_date' => $day('+1 day'), 'create_order_date' => $day('-5 days') . ' 09:00:00', 'id_proforma' => 1]);
    $insert('document_proforma', ['id' => 1, 'doc_num' => 'TEST/PF/1', 'id_customer' => 1, 'established_date' => $day('-5 days'), 'status' => 'issued']);
    $insert('document_proforma_product', ['id_proforma' => 1, 'id_product' => 1, 'product_name' => 'Bułka testowa', 'quantity' => 10, 'total_price_net' => 200]);
    foreach ([1, 2] as $order) $insert('customer_order_product', ['id_order' => $order, 'id_product' => 1, 'quantity_carton' => 10, 'expected_quantity_carton' => 10, 'purchase_price' => 20]);
    $insert('document_wdt', ['id' => 1, 'doc_num' => 'TEST/WDT/1', 'id_customer' => 1, 'established_date' => $shipped, 'invoiced_date' => $shipped, 'shipping_date' => $shipped, 'consignee_name' => 'Klient testowy', 'total_weight' => '48', 'palette_nums' => '1',
        'total_net' => '200', 'currency' => 'EUR']);
    $insert('document_wdt_product', ['id_document_wdt' => 1, 'price_carton' => 20, 'total_net' => 200, 'price_brut' => 200, 'weight_carton' => 4.8, 'weight_carton_total' => 48, 'price_per_piece' => 0.33] + $line);
    $insert('document_wz', ['id' => 1, 'doc_num' => 'TEST/WZ/1', 'id_customer' => 1]);
    $insert('document_wz_product', ['id_document_wz' => 1, 'id_product' => 1, 'name' => 'Bułka testowa', 'code' => 'BT', 'quantity' => 10, 'weight_unit' => 4.8, 'weight_total' => 48, 'ppc' => 60]);
    $insert('document_cmr', ['id_document_wz' => 1, 'id' => 1, 'doc_num' => 'TEST/CMR/1', 'id_customer' => 1]);
    $insert('document_cmr_packages', ['id_document_cmr' => 1, 'name' => 'Pieczywo mrożone', 'quantity' => 10, 'packing_method' => 'karton', 'gross_weight' => 48, 'volume_m3' => 0.5]);
    $insert('shipment_log', ['id' => 1, 'shipment_date' => $shipped, 'id_customer' => 1, 'id_wz' => 1, 'id_cmr' => 1, 'id_wdt' => 1]);
    $company = ['id' => 1];
    foreach (['wz', 'cmr', 'wdt', 'proforma'] as $doc) $company += ["{$doc}_company_name" => 'SL FOOD TEST', "{$doc}_company_address_1" => 'ul. Testowa 1', "{$doc}_company_address_2" => '00-001 Test'] + ($doc === 'cmr' ? [] : ["{$doc}_company_nip" => 'PL0000000000']);
    $insert('erp_company_data', $company);
    $pdo->prepare('SET SESSION sql_mode = ?')->execute([$mode]);
}
