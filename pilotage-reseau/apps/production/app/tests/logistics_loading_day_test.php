<?php
declare(strict_types=1);

// Jour de chargement (Dzień wysyłki, tablica logistyki, dni wysyłki) : une commande déjà fermée ne revient pas dans un
// autre jour quand sa date d'envoi est changée après coup. Base jetable sur la MariaDB locale ; données fictives.
require_once __DIR__ . '/../App/Domain/Client/Order/CustomerOrderStatus.php';
require_once __DIR__ . '/../App/Domain/Client/Order/OpenOrders.php';

use App\Domain\Client\Order\OpenOrders;

$fail = 0;
$check = static function (bool $cond, string $label) use (&$fail): void { echo ($cond ? 'ok   ' : 'FAIL ') . $label . "\n"; $fail += $cond ? 0 : 1; };
$dsn = (getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock') . ';charset=utf8mb4';
try {
    $pdo = new PDO($dsn, getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (\Throwable $e) {
    echo "logistics_loading_day_test: SKIPPED (pas de MariaDB locale)\n";
    exit(0);
}
$db = 'tfb_loading_day_' . getmypid();
$pdo->exec("CREATE DATABASE `$db`"); $pdo->exec("USE `$db`");
try {
    $pdo->exec('CREATE TABLE document_wdt (id INT PRIMARY KEY, shipping_date DATE NULL)');
    $pdo->exec('CREATE TABLE customer_order (id INT PRIMARY KEY, status INT, id_wdt INT NULL, expected_shipping_date DATETIME, update_status_date DATETIME NULL)');
    $pdo->exec("INSERT INTO document_wdt VALUES (50, '2026-12-30')");
    $pdo->exec("INSERT INTO customer_order VALUES
        (1, 1, NULL, '2027-01-01', NULL),                  -- ouverte du 01.01
        (2, 3, NULL, '2027-01-01', '2026-12-26 18:00'),    -- « Tak, wysłano » le 26.12, date changée au 01.01 ensuite
        (3, 3, 50,   '2027-01-01', '2026-12-30 17:00'),    -- partie avec la WDT du 30.12, date changée au 01.01 ensuite
        (4, 3, 51,   '2027-01-01', '2027-01-01 16:00'),    -- Wyślij dzień du 01.01 (WDT sans date) : reste au 01.01
        (5, 3, NULL, '2027-01-01', '2027-01-01 16:00'),    -- « Tak, wysłano » le jour même : reste au 01.01
        (6, 5, NULL, '2027-01-01', '2026-12-27 10:00'),    -- archivée « Nie » : jamais
        (7, 1, 50,   '2027-01-01', NULL)                   -- ouverte avec WDT du 30.12 : au 30.12");
    $ids = static fn(string $day): array => array_map('intval', $pdo->query('SELECT co.id FROM customer_order co WHERE '
        . OpenOrders::loadingDateSql('co') . " = '$day' AND " . OpenOrders::loadingSql('co') . ' ORDER BY co.id')->fetchAll(PDO::FETCH_COLUMN));
    $check($ids('2027-01-01') === [1, 4, 5], 'le 01.01 : la commande ouverte et celles parties ce jour-là, pas les fermées déplacées');
    $check($ids('2026-12-30') === [3, 7], 'une commande avec WDT reste au jour de sa WDT');
    $check($ids('2026-12-26') === [], 'une commande fermée sans WDT puis déplacée ne compte nulle part');
    // Le WHERE garde son sens quand on y ajoute « OR » : la condition est entre parenthèses.
    $check(str_starts_with(OpenOrders::loadingSql('co'), '((') && str_ends_with(OpenOrders::loadingSql('co'), ')))'), 'condition entre parenthèses');
} finally {
    $pdo->exec("DROP DATABASE `$db`");
}
foreach (['Logistics/LogisticsRepository.php' => 2, 'Logistics/LogisticsBoardRepository.php' => 1] as $file => $n) {
    $src = (string) file_get_contents(__DIR__ . '/../App/Repositories/' . $file);
    $check(substr_count($src, 'OpenOrders::loadingDateSql(') >= $n && !str_contains($src, 'DATE(co.expected_shipping_date) = ?'), "$file compte par jour de chargement");
}
echo $fail ? "\n$fail FAIL\n" : "\nlogistics_loading_day_test: OK\n";
exit($fail ? 1 : 0);
