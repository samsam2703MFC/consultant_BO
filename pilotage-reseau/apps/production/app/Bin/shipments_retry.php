<?php
// Bin/shipments_retry.php : file « Wysyłka → sklep » (webhook_outbox_shipments), une passe (aussi lancée par Bin/mail_dispatch.php).
//   php Bin/shipments_retry.php                          envoie les lignes dues (interrupteur system.auto_send)
//   php Bin/shipments_retry.php --inspect                état de la file, lignes « processing » (lecture seule)
//   php Bin/shipments_retry.php --recover-reviewed-id=N  ligne « processing » d'un worker arrêté, vérifiée à la main : rendue à la file
use App\Repositories\Client\Order\ShipmentOutboxRepository;
use App\Services\Client\Order\ShipmentOutboxDispatcher;
use Dotenv\Dotenv;

require __DIR__ . '/../public/vendor/autoload.php';

$root = dirname(__DIR__);
if (file_exists($root . '/.env')) {
    Dotenv::createImmutable($root)->safeLoad();
}

$container = require __DIR__ . '/../App/Core/bootstrap.php';
$option = $argv[1] ?? '';
try {
    if ($option === '--inspect') {
        echo json_encode($container->get(ShipmentOutboxRepository::class)->inspect(), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . PHP_EOL;
        exit(0);
    }
    if (preg_match('/^--recover-reviewed-id=([1-9][0-9]*)$/D', $option, $match)) {
        $recovered = $container->get(ShipmentOutboxRepository::class)->recoverReviewed((int) $match[1]);
        echo json_encode(['recovered' => $recovered], JSON_THROW_ON_ERROR) . PHP_EOL;
        exit($recovered ? 0 : 1);
    }
    if ($option !== '') {
        fwrite(STDERR, "INVALID_WORKER_ARGUMENT\n");
        exit(1);
    }
} catch (Throwable $e) {
    fwrite(STDERR, "SHIPMENT_WORKER_UNAVAILABLE\n");
    exit(1);
}
// [295] Interrupteur des envois automatiques (Ustawienia › Parametry, system.auto_send) : à 0, ce script ne fait rien.
if (App\Core\AutoSend::skip('shipments_retry')) exit(0);
echo json_encode($container->get(ShipmentOutboxDispatcher::class)->dispatchDue(50)) . PHP_EOL;
