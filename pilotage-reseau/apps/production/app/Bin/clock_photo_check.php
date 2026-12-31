#!/usr/bin/env php
<?php
declare(strict_types=1);
/*
 * Zdjęcia odzieży roboczej z odbić : usuwa obrazy starsze niż clock.photo_days, potem sprawdza nowe zdjęcia przez AI
 * (klucz : Ustawienia › Asystent AI ; wyłącznik : clock.photo_ai). Niczego nie wysyła do ludzi i niczego nie zatwierdza.
 *   php Bin/clock_photo_check.php     cron co minutę (przez Bin/cron.php : jeden przebieg naraz)
 * W dzienniku tylko liczby i komunikat wspólnego błędu (klucz, sieć) — bez nazwisk, bez obrazu, bez klucza.
 */
error_reporting(E_ALL & ~E_DEPRECATED & ~E_NOTICE);
ini_set('display_errors', '0');

require_once __DIR__ . '/../App/Core/init.php';

$container = require __DIR__ . '/../App/Core/bootstrap.php';
try {
    $r = $container->get(App\Services\Workshop\Execution\ClockPhotoCheckService::class)->run();
    if ($r['purged'] + $r['checked'] + $r['failed'] > 0) echo json_encode(['clock_photo_check' => $r], JSON_UNESCAPED_UNICODE) . PHP_EOL;
    exit($r['error'] !== null ? 1 : 0);
} catch (Throwable $e) {
    // Klasa błędu tylko : komunikat SQL mógłby zawierać dane.
    echo json_encode(['clock_photo_check' => ['error' => get_class($e)]]) . PHP_EOL;
    exit(1);
}
