<?php
declare(strict_types=1);
/*
 * Język komunikacji klienta : migracja 290 (przepisanie z kolumny oryginalnego ERP, wybór ręczny zachowany, bez kolumny
 * oryginału bez skutku), kontrola języka przy każdym zapisie, odpowiedź 422 na PATCH. Baza jednorazowa.
 *
 *   php tests/client_language_test.php        (TFB_TEST_DSN / _USER / _PASS jak w innych testach)
 */
require_once __DIR__ . '/../public/vendor/autoload.php';

use App\Controllers\Web\Client\ClientController;
use App\Exceptions\CustomException;
use App\Repositories\Client\ClientRepository;
use App\Services\Client\ClientService;
use App\Services\Workshop\Migration\MigrationRunner;

$fail = 0;
$check = function (bool $ok, string $label) use (&$fail) { echo ($ok ? 'ok   ' : 'FAIL ') . $label . "\n"; if (!$ok) $fail++; };

// 1. Kontrola przy zapisie (bez bazy).
$clients = new class extends ClientRepository {
    public array $saved = [];
    public function __construct() {}
    public function update(mixed $id, array $data, $id_column = 'id'): bool { $this->saved[] = $data; return true; }
};
$service = (new ReflectionClass(ClientService::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(ClientService::class, 'clientRepository'))->setValue($service, $clients);
foreach (['xx', '', null, ['pl']] as $bad) {
    $code = 0;
    try { $service->update(1, ['communication_lang' => $bad]); } catch (CustomException $e) { $code = $e->getCode(); }
    $check($code === 422, 'język odrzucony : ' . json_encode($bad));
}
$check($clients->saved === [], 'nic nie zapisane przy złym języku');
$service->update(1, ['communication_lang' => 'nl']);
$service->update(1, ['active' => 0]);
$check($clients->saved === [['communication_lang' => 'nl'], ['active' => 0]], 'poprawny język i zapis bez języka przechodzą');
$check(isset($service->validate(['communication_lang' => 'xx'])['communication_lang']) && !isset($service->validate(['communication_lang' => 'pl'])['communication_lang']), 'formularz : ta sama lista języków');

$controller = new class extends ClientController {
    public array $body = [];
    public function __construct() {}
    protected function getJson(\Symfony\Component\HttpFoundation\Request $request): array { return $this->body; }
};
(new ReflectionProperty(ClientController::class, 'clientService'))->setValue($controller, $service);
$controller->body = ['id' => 1, 'communication_lang' => 'xx'];
$response = $controller->ajaxUpdateClient(1);
$check($response->getStatusCode() === 422 && str_contains((string) json_decode($response->getContent(), true)['message'], 'język'), 'PATCH : 422 z komunikatem zamiast błędu serwera');
$controller->body = ['id' => 1, 'active' => 1];
$check($controller->ajaxUpdateClient(1)->getStatusCode() === 200, 'PATCH « Aktywny » : bez zmian');

// 2. Migracja.
$db = 'erp_prix_client_language_test';
try {
    $pdo = new PDO((getenv('TFB_TEST_DSN') ?: 'mysql:unix_socket=/run/mysqld/mysqld.sock') . ';charset=utf8mb4', getenv('TFB_TEST_USER') ?: 'root', getenv('TFB_TEST_PASS') ?: '',
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
} catch (PDOException $e) {
    echo "client_language_test: baza pominięta ({$e->getMessage()})\n";
    exit($fail ? 1 : 0);
}
$pdo->exec("DROP DATABASE IF EXISTS {$db}");
$pdo->exec("CREATE DATABASE {$db} CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
try {
    $pdo->exec("USE {$db}");
    $pdo->exec("CREATE TABLE customer (id INT PRIMARY KEY, id_country INT NULL, fac_country VARCHAR(50) NULL, default_document_lang INT NULL, communication_lang CHAR(2) NOT NULL DEFAULT 'fr')");
    $pdo->exec("INSERT INTO customer VALUES (1, 2, 'Belgia', 2, 'fr'), (2, 1, 'Polska', 1, 'pl'), (3, 3, 'Holandia', 1, 'en'), (4, 1, 'Polska', 1, 'pl'), (5, 3, 'Niemcy', 1, 'fr'), (6, 2, 'Belgia', 2, 'pl')");
    $apply = function () use ($pdo) { foreach (MigrationRunner::splitStatements((string) file_get_contents(__DIR__ . '/../migrations/tfb/290_client_language_from_origin.sql')) as $sql) $pdo->exec($sql); };
    $langs = fn() => $pdo->query('SELECT id, communication_lang FROM customer ORDER BY id')->fetchAll(PDO::FETCH_KEY_PAIR);
    $before = $langs();
    $apply();
    $check($langs() === $before, 'bez kolumny oryginału : bez skutku');
    // Inne porównywanie znaków niż u nas, jak w bazie MySQL 8 oryginału.
    $pdo->exec("ALTER TABLE customer ADD COLUMN communication_language CHAR(2) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL");
    foreach ([1 => 'nl', 2 => 'en', 3 => 'nl', 5 => 'de', 6 => 'nl'] as $id => $lang) $pdo->exec("UPDATE customer SET communication_language = '{$lang}' WHERE id = {$id}");
    $apply(); $apply();
    $check($langs() === [1 => 'nl', 2 => 'en', 3 => 'en', 4 => 'pl', 5 => 'fr', 6 => 'pl'],
        'przepisane przy wartości początkowej (1, 2) ; wybór ręczny (3, 6), brak wyboru (4) i nieznany język (5) bez zmian');
    $check($pdo->query('SELECT communication_language FROM customer WHERE id = 3')->fetchColumn() === 'nl', 'kolumna oryginału nietknięta');
} finally {
    $pdo->exec("DROP DATABASE IF EXISTS {$db}");
}
echo $fail ? "client_language_test: {$fail} FAIL\n" : "client_language_test: OK\n";
exit($fail ? 1 : 0);
