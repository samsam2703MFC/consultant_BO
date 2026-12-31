#!/usr/bin/env php
<?php
// Bin/franchise_checks.php : co godzinę (cron) porównuje ceny w sklepach i katalog produktów każdej aktywnej sieci franczyzowej z ERP.
// Tylko odczyt po stronie sieci : niczego nie wysyła, także zmian jeszcze niewysłanych. Interrupteur system.auto_send : à 0, rien.
// Bez aktywnego połączenia (Ustawienia › Aplikacja franczyzy) : żadnego zapytania.
declare(strict_types=1);

use App\Services\Integration\FranchiseCatalogCheckService;
use App\Services\Integration\FranchisePriceCheckService;

require __DIR__ . '/../public/vendor/autoload.php';
$root = dirname(__DIR__);
if (file_exists($root . '/.env')) Dotenv\Dotenv::createImmutable($root)->safeLoad();
if (App\Core\AutoSend::skip('franchise_checks') || App\Core\ShopCollector::skip('franchise_checks')) exit(0);

// Jeden przebieg naraz : przy wolnej sieci następna godzina może zacząć się wcześniej.
$lock = fopen(sys_get_temp_dir() . '/erp_franchise_checks.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    echo json_encode(['script' => 'franchise_checks', 'skipped' => 'already running']) . PHP_EOL;
    exit(0);
}
try {
    $container = require __DIR__ . '/../App/Core/bootstrap.php';
    $prices = $container->get(FranchisePriceCheckService::class)->runAll();
    $products = $container->get(FranchiseCatalogCheckService::class)->runAll();
} catch (Throwable $e) {
    fwrite(STDERR, "FRANCHISE_CHECKS_UNAVAILABLE\n");
    exit(1);
}
echo json_encode(['script' => 'franchise_checks'] + ($products ? compact('prices', 'products') : ['skipped' => 'NO_ACTIVE_CONNECTIONS'])) . PHP_EOL;
exit(array_filter([...$prices, ...$products], static fn(array $r) => !empty($r['failed'])) ? 1 : 0);
